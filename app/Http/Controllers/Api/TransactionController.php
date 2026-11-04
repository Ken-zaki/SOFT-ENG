<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTransactionRequest;
use App\Jobs\SyncGoogleSheets;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\SyncEvent;
use App\Models\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

class TransactionController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Transaction::with(['asset:id,name,asset_code', 'user:id,name', 'processor:id,name'])
            ->when(request()->filled('type'), fn ($query) => $query->where('type', request('type')))
            ->latest()->paginate(20));
    }

    public function damagedItems(): JsonResponse
    {
        $assets = Asset::with(['category:id,name', 'transactions' => function ($query): void {
            $query->where(function ($query): void {
                $query->where('damaged_quantity', '>', 0)
                    ->orWhereIn('type', ['send_to_repair', 'mark_repaired', 'write_off']);
            })->with(['user:id,name', 'processor:id,name'])->latest();
        }])->where('damaged_quantity', '>', 0)
            ->when(request()->filled('search'), function ($query): void {
                $search = request('search');
                $query->where(fn ($query) => $query->where('name', 'like', '%'.$search.'%')->orWhere('asset_code', 'like', '%'.$search.'%'));
            })->latest()->paginate(20);

        return response()->json($assets);
    }

    public function store(StoreTransactionRequest $request): JsonResponse
    {
        $data = $request->validated();
        $existingById = ! empty($data['id']) ? Transaction::find($data['id']) : null;
        $existingByKey = ! empty($data['idempotency_key'])
            ? Transaction::where('idempotency_key', $data['idempotency_key'])->first()
            : null;
        if ($existingById && $existingByKey && $existingById->id !== $existingByKey->id) {
            return $this->idempotencyConflictResponse();
        }
        $existing = $existingById ?? $existingByKey;
        if ($existing) {
            if (! $this->isIdenticalReplay($request, $data, $existing)) {
                return $this->idempotencyConflictResponse();
            }

            return response()->json($existing->load(['asset', 'user', 'processor']));
        }

        $transaction = DB::transaction(function () use ($request, $data) {
            $asset = Asset::lockForUpdate()->findOrFail($data['asset_id']);
            $type = $data['type'];
            $quantity = $data['quantity'];
            $damagedQuantity = $data['damaged_quantity'] ?? 0;
            $borrowTransactionId = $data['borrow_transaction_id'] ?? null;
            $isConsumable = $asset->category?->name === 'Consumable';
            if ($isConsumable && ($damagedQuantity > 0 || in_array($type, ['send_to_repair', 'mark_repaired', 'write_off'], true))) {
                abort(422, 'Damage tracking does not apply to consumable items.');
            }
            if ($type === 'adjust' && $request->user()->role !== 'admin') {
                abort(403, 'Only admins can adjust stock.');
            }
            if ($type === 'receive') {
                $asset->total_quantity += $quantity;
                $asset->available_quantity += $quantity;
            } elseif ($type === 'adjust') {
                if (blank($request->validated('notes'))) {
                    abort(422, 'An adjustment reason is required.');
                }
                if ($request->validated('direction') === 'decrease') {
                    if ($quantity > $asset->available_quantity) {
                        abort(422, 'Stock cannot be reduced below borrowed, maintenance, or damaged quantities.');
                    }
                    $asset->total_quantity -= $quantity;
                    $asset->available_quantity -= $quantity;
                } else {
                    $asset->total_quantity += $quantity;
                    $asset->available_quantity += $quantity;
                }
            } elseif ($type === 'send_to_repair') {
                if ($quantity > $asset->damaged_quantity) {
                    abort(422, 'The requested quantity exceeds damaged stock.');
                }
                $asset->damaged_quantity -= $quantity;
                $asset->maintenance_quantity += $quantity;
            } elseif ($type === 'mark_repaired') {
                $source = $request->validated('source_state');
                $sourceQuantity = $source === 'maintenance' ? $asset->maintenance_quantity : $asset->damaged_quantity;
                if ($quantity > $sourceQuantity) {
                    abort(422, 'The requested quantity exceeds '.$source.' stock.');
                }
                if ($source === 'maintenance') {
                    $asset->maintenance_quantity -= $quantity;
                } else {
                    $asset->damaged_quantity -= $quantity;
                }
                $asset->available_quantity += $quantity;
            } elseif ($type === 'write_off') {
                if ($request->user()->role !== 'admin') {
                    abort(403, 'Only admins can write off damaged stock.');
                }
                if (blank($request->validated('notes'))) {
                    abort(422, 'A write-off reason is required.');
                }
                if ($quantity > $asset->damaged_quantity) {
                    abort(422, 'The requested quantity exceeds damaged stock.');
                }
                $asset->damaged_quantity -= $quantity;
                $asset->total_quantity -= $quantity;
            }
            if ($isConsumable && $type !== 'issue') {
                if (in_array($type, ['receive', 'adjust'], true)) {
                } else {
                    abort(422, 'Consumable items can only be issued or used; they cannot be borrowed or returned.');
                }
            }
            if (! $isConsumable && $type === 'issue') {
                abort(422, 'Only consumable items can be issued or used.');
            }
            if ($type === 'borrow' && $quantity > $asset->available_quantity) {
                abort(422, 'The requested quantity exceeds available stock.');
            }
            if ($type === 'return' && $quantity > $asset->borrowed_quantity) {
                abort(422, 'The returned quantity exceeds borrowed stock.');
            }
            if ($type === 'return' && $damagedQuantity > $quantity) {
                abort(422, 'Damaged quantity cannot exceed returned quantity.');
            }
            if ($type === 'return' && $borrowTransactionId !== null) {
                $borrowTransaction = Transaction::query()
                    ->whereKey($borrowTransactionId)
                    ->where('asset_id', $asset->id)
                    ->where('type', 'borrow')
                    ->exists();
                if (! $borrowTransaction) {
                    abort(422, 'The referenced borrow transaction was not found for this asset.');
                }
            }
            if ($type === 'return' && $damagedQuantity > 0 && blank($request->validated('notes'))) {
                abort(422, 'Notes are required when marking returned units as damaged.');
            }
            if ($type === 'borrow') {
                $asset->available_quantity -= $quantity;
                $asset->borrowed_quantity += $quantity;
            } elseif ($type === 'issue') {
                if ($quantity > $asset->available_quantity) {
                    abort(422, 'The requested quantity exceeds available stock.');
                }
                $asset->available_quantity -= $quantity;
                $asset->total_quantity -= $quantity;
            } elseif ($type === 'return') {
                $asset->borrowed_quantity -= $quantity;
                $asset->available_quantity += $quantity - $damagedQuantity;
                $asset->damaged_quantity += $damagedQuantity;
            }
            if ($asset->total_quantity !== $asset->available_quantity + $asset->borrowed_quantity + $asset->maintenance_quantity + $asset->damaged_quantity) {
                abort(422, 'Stock quantities must remain balanced.');
            }
            $asset->status = $asset->available_quantity > 0 ? 'available' : ($asset->borrowed_quantity > 0 ? 'borrowed' : $asset->status);
            $asset->save();
            $transactionData = $data + [
                'user_id' => $data['user_id'] ?? $request->user()->id,
                'processed_by' => $request->user()->id,
                'completed_at' => $type === 'return' ? now() : null,
            ];
            $transactionId = $transactionData['id'] ?? null;
            unset($transactionData['id']);
            $transaction = new Transaction($transactionData);
            if ($transactionId !== null) {
                $transaction->id = $transactionId;
            }
            $transaction->save();
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => $type === 'receive' ? 'stock_received' : ($type === 'adjust' ? 'stock_adjusted' : 'transaction_recorded'),
                'auditable_type' => Asset::class,
                'auditable_id' => $asset->id,
                'metadata' => ['transaction_id' => $transaction->id, 'quantity' => $quantity],
            ]);
            $assetEvent = SyncEvent::create(['entity_type' => Asset::class, 'entity_id' => $asset->id, 'payload' => $asset->fresh()->load('category')->toArray()]);
            $transactionEvent = SyncEvent::create(['entity_type' => Transaction::class, 'entity_id' => $transaction->id, 'payload' => $transaction->fresh()->load(['asset', 'user', 'processor'])->toArray()]);
            SyncGoogleSheets::dispatch($assetEvent->id)->afterCommit();
            SyncGoogleSheets::dispatch($transactionEvent->id)->afterCommit();

            return $transaction;
        });

        return response()->json($transaction->load(['asset', 'user', 'processor']), 201);
    }

    private function isIdenticalReplay(StoreTransactionRequest $request, array $data, Transaction $existing): bool
    {
        $fields = ['asset_id', 'user_id', 'type', 'quantity', 'damaged_quantity', 'destination', 'notes', 'due_at', 'return_condition', 'direction', 'source_state', 'borrow_transaction_id', 'occurred_at'];
        $requested = [];
        $stored = [];
        foreach ($fields as $field) {
            $requested[$field] = $data[$field]
                ?? ($field === 'user_id' ? $request->user()->id : ($field === 'damaged_quantity' ? 0 : null));
            $stored[$field] = $existing->{$field};
            if ($field === 'occurred_at' && $requested[$field] !== null) {
                $requested[$field] = Carbon::parse($requested[$field])->toISOString();
                $stored[$field] = Carbon::parse($stored[$field])->toISOString();
            }
        }

        return (int) $existing->processed_by === (int) $request->user()->id
            && $requested === $stored;
    }

    private function idempotencyConflictResponse(): JsonResponse
    {
        return response()->json([
            'message' => 'This operation identifier was already used with a different user or payload.',
            'code' => 'idempotency_conflict',
        ], 409);
    }
}
