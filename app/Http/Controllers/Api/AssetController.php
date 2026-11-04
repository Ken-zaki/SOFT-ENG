<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAssetRequest;
use App\Jobs\SyncGoogleSheets;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\SyncEvent;
use App\Models\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AssetController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $assets = Asset::with('category:id,name')
            ->when($request->string('search')->isNotEmpty(), fn ($q) => $q->where(fn ($query) => $query->where('name', 'like', '%'.$request->string('search').'%')->orWhere('asset_code', 'like', '%'.$request->string('search').'%')))
            ->when($request->string('status')->isNotEmpty(), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->string('category_id')->isNotEmpty(), fn ($q) => $q->where('category_id', $request->string('category_id')))
            ->when($request->boolean('has_damaged'), fn ($q) => $q->where('damaged_quantity', '>', 0))
            ->latest()->paginate(20);

        return response()->json($assets);
    }

    public function store(StoreAssetRequest $request): JsonResponse
    {
        $asset = DB::transaction(function () use ($request): Asset {
            $data = $request->validated();
            $assetId = $data['id'] ?? null;
            if ($assetId !== null && ($existing = Asset::find($assetId))) {
                $replayFields = ['asset_code', 'name', 'category_id', 'description', 'location', 'status', 'total_quantity'];
                foreach ($replayFields as $field) {
                    if (array_key_exists($field, $data) && (string) $existing->{$field} !== (string) $data[$field]) {
                        return response()->json(['message' => 'This asset operation was already used with a different payload.', 'code' => 'idempotency_conflict'], 409);
                    }
                }

                return response()->json($existing->load('category'), 200);
            }
            $qrToken = $data['qr_token'] ?? null;
            $initialQuantity = $data['total_quantity'] ?? null;
            $occurredAt = $data['occurred_at'] ?? null;
            unset($data['qr_token']);
            unset($data['id']);
            unset($data['idempotency_key'], $data['occurred_at']);
            $asset = new Asset($data + ['created_by' => $request->user()->id]);
            if ($assetId !== null) {
                $asset->id = $assetId;
            }
            if ($qrToken !== null) {
                $asset->qr_token = $qrToken;
            }
            $asset->save();
            if ($initialQuantity !== null) {
                $initialTransaction = Transaction::create([
                    'asset_id' => $asset->id,
                    'user_id' => $request->user()->id,
                    'processed_by' => $request->user()->id,
                    'type' => 'receive',
                    'quantity' => $initialQuantity,
                    'notes' => 'Initial stock',
                    'occurred_at' => $occurredAt,
                ]);
                AuditLog::create([
                    'user_id' => $request->user()->id,
                    'action' => 'asset_created',
                    'auditable_type' => Asset::class,
                    'auditable_id' => $asset->id,
                    'metadata' => ['transaction_id' => $initialTransaction->id, 'quantity' => $initialQuantity],
                ]);
                $transactionEvent = SyncEvent::create(['entity_type' => Transaction::class, 'entity_id' => $initialTransaction->id, 'payload' => $initialTransaction->load(['asset', 'user', 'processor'])->toArray()]);
                SyncGoogleSheets::dispatch($transactionEvent->id)->afterCommit();
            }
            $event = SyncEvent::create(['entity_type' => Asset::class, 'entity_id' => $asset->id, 'payload' => $asset->load('category')->toArray()]);
            SyncGoogleSheets::dispatch($event->id)->afterCommit();

            return $asset;
        });

        return response()->json($asset->load('category'), 201);
    }

    public function show(Asset $asset): JsonResponse
    {
        return response()->json($asset->load(['category', 'transactions.user', 'transactions.processor', 'maintenanceRecords']));
    }

    public function update(StoreAssetRequest $request, Asset $asset): JsonResponse
    {
        DB::transaction(function () use ($request, $asset): void {
            $data = $request->validated();
            $asset->update($data);
            $event = SyncEvent::create(['entity_type' => Asset::class, 'entity_id' => $asset->id, 'payload' => $asset->fresh()->load('category')->toArray()]);
            SyncGoogleSheets::dispatch($event->id)->afterCommit();
        });

        return response()->json($asset->fresh()->load('category'));
    }

    public function scan(string $token): JsonResponse
    {
        $asset = Asset::where('qr_token', $token)->firstOrFail();

        return response()->json($asset->load(['category', 'transactions.user', 'maintenanceRecords']));
    }

    public function syncStatus(): JsonResponse
    {
        Gate::authorize('viewAny', SyncEvent::class);

        return response()->json([
            'counts' => SyncEvent::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'last_success_at' => SyncEvent::where('status', 'synced')->max('processed_at'),
            'last_error' => SyncEvent::where('status', 'failed')->latest('updated_at')->value('last_error'),
        ]);
    }

    public function failedSyncs(): JsonResponse
    {
        Gate::authorize('viewAny', SyncEvent::class);

        return response()->json(SyncEvent::where('status', 'failed')->latest()->paginate(25));
    }

    public function retrySync(SyncEvent $syncEvent): JsonResponse
    {
        Gate::authorize('retry', $syncEvent);
        $syncEvent->update(['status' => 'pending']);
        SyncGoogleSheets::dispatch($syncEvent->id)->afterCommit();

        return response()->json(['message' => 'Synchronization queued.']);
    }

    public function retryAllSyncs(): JsonResponse
    {
        Gate::authorize('viewAny', SyncEvent::class);
        $count = 0;
        SyncEvent::where('status', 'failed')->each(function (SyncEvent $event) use (&$count): void {
            $event->update(['status' => 'pending']);
            SyncGoogleSheets::dispatch($event->id)->afterCommit();
            $count++;
        });

        return response()->json(['message' => 'Failed synchronizations queued.', 'count' => $count]);
    }

    public function resyncAll(): JsonResponse
    {
        Gate::authorize('viewAny', SyncEvent::class);
        $count = DB::transaction(function (): int {
            $count = 0;
            Asset::with('category')->chunkById(100, function ($assets) use (&$count): void {
                foreach ($assets as $asset) {
                    $event = SyncEvent::create(['entity_type' => Asset::class, 'entity_id' => $asset->id, 'payload' => $asset->toArray()]);
                    SyncGoogleSheets::dispatch($event->id)->afterCommit();
                    $count++;
                }
            });

            return $count;
        });

        return response()->json(['message' => 'Asset re-synchronization queued.', 'count' => $count]);
    }

    public function destroy(Request $request, Asset $asset): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        $asset->delete();

        return response()->json(['message' => 'Asset archived.']);
    }
}
