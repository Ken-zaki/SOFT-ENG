<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Asset extends Model
{
    use HasUuids, SoftDeletes;

    protected $appends = ['qr_url'];

    protected $fillable = ['asset_code', 'name', 'category_id', 'description', 'serial_number', 'location', 'status', 'acquisition_cost', 'acquired_at', 'created_by', 'total_quantity', 'available_quantity', 'borrowed_quantity', 'maintenance_quantity', 'damaged_quantity'];

    protected function casts(): array
    {
        return ['acquired_at' => 'date', 'acquisition_cost' => 'decimal:2', 'total_quantity' => 'integer', 'available_quantity' => 'integer', 'borrowed_quantity' => 'integer', 'maintenance_quantity' => 'integer', 'damaged_quantity' => 'integer'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function maintenanceRecords(): HasMany
    {
        return $this->hasMany(MaintenanceRecord::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected static function booted(): void
    {
        static::creating(function (self $asset): void {
            $asset->qr_token ??= static::newUniqueQrToken();
            $asset->total_quantity ??= 1;
            $asset->available_quantity ??= $asset->total_quantity;
            $asset->borrowed_quantity ??= 0;
            $asset->maintenance_quantity ??= 0;
            $asset->damaged_quantity ??= 0;
        });
    }

    public function getKeyType(): string
    {
        return 'string';
    }

    public function getIncrementing(): bool
    {
        return false;
    }

    public function getQrUrlAttribute(): string
    {
        return url('/scan/'.$this->qr_token);
    }

    private static function newUniqueQrToken(): string
    {
        do {
            $token = str()->random(48);
        } while (static::where('qr_token', $token)->exists());

        return $token;
    }
}
