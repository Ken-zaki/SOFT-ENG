<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    use HasUuids;

    protected $fillable = ['asset_id', 'user_id', 'processed_by', 'type', 'quantity', 'damaged_quantity', 'destination', 'notes', 'due_at', 'completed_at', 'idempotency_key', 'return_condition', 'direction', 'source_state', 'borrow_transaction_id', 'occurred_at'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'completed_at' => 'datetime', 'occurred_at' => 'datetime', 'quantity' => 'integer', 'damaged_quantity' => 'integer'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }
}
