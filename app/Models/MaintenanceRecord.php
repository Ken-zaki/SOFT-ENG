<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaintenanceRecord extends Model
{
    use HasUuids;

    protected $fillable = ['id', 'asset_id', 'reported_by', 'title', 'description', 'status', 'cost', 'resolved_at', 'idempotency_key', 'occurred_at'];

    protected function casts(): array
    {
        return ['cost' => 'decimal:2', 'resolved_at' => 'datetime', 'occurred_at' => 'datetime'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }
}
