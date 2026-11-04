<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SyncGoogleSheets;
use App\Models\Asset;
use App\Models\MaintenanceRecord;
use App\Models\SyncEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

class MaintenanceRecordController extends Controller
{
    public function store(Request $request, Asset $asset): JsonResponse
    {
        abort_unless(in_array($request->user()->role, ['admin', 'manager'], true), 403);
        $data = $request->validate([
            'id' => ['sometimes', 'uuid'],
            'idempotency_key' => ['sometimes', 'string', 'max:100'],
            'occurred_at' => ['nullable', 'date'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'cost' => ['nullable', 'numeric', 'min:0'],
        ]);
        if (! empty($data['id']) && ($existingById = MaintenanceRecord::find($data['id']))) {
            return response()->json($existingById, 200);
        }
        if (! empty($data['idempotency_key'])) {
            $existing = MaintenanceRecord::where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                if ($existing->reported_by !== $request->user()->id || $existing->title !== $data['title'] || $existing->description !== ($data['description'] ?? null)) {
                    return response()->json(['message' => 'This maintenance operation was already used with a different payload.', 'code' => 'idempotency_conflict'], 409);
                }

                return response()->json($existing, 200);
            }
        }
        if (! empty($data['occurred_at'])) {
            $occurredAt = Carbon::parse($data['occurred_at']);
            abort_if($occurredAt->isAfter(now()->addMinutes(5)) || $occurredAt->isBefore(now()->subDays(30)), 422, 'The occurred time must be within the last 30 days and not more than 5 minutes ahead.');
        }

        $record = DB::transaction(function () use ($request, $asset, $data): MaintenanceRecord {
            $record = $asset->maintenanceRecords()->create($data + ['reported_by' => $request->user()->id]);
            $asset->status = 'maintenance';
            $asset->save();
            $event = SyncEvent::create([
                'entity_type' => MaintenanceRecord::class,
                'entity_id' => $record->id,
                'payload' => $record->load('asset')->toArray(),
            ]);
            SyncGoogleSheets::dispatch($event->id)->afterCommit();

            return $record;
        });

        return response()->json($record, 201);
    }
}
