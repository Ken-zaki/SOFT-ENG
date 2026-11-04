<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SyncEvent extends Model
{
    protected $fillable = ['entity_type', 'entity_id', 'payload', 'status', 'attempts', 'last_error', 'processed_at'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'processed_at' => 'datetime'];
    }

    public function assetId(): ?string
    {
        return $this->entity_type === Asset::class
            ? $this->entity_id
            : ($this->payload['asset_id'] ?? null);
    }
}
