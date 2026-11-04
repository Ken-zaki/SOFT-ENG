<?php

namespace App\Jobs;

use App\Models\Asset;
use App\Models\SyncEvent;
use App\Services\GoogleSheetsSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

class SyncGoogleSheets implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public int $syncEventId) {}

    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('google-sheets-sync'))->releaseAfter(10)->expireAfter(120)];
    }

    public function handle(GoogleSheetsSyncService $service): void
    {
        $event = SyncEvent::findOrFail($this->syncEventId);
        if ($event->status === 'synced') {
            return;
        }

        $assetId = $event->assetId();
        if ($assetId && SyncEvent::where(function ($query) use ($event): void {
            $query->where('created_at', '<', $event->created_at)
                ->orWhere(function ($query) use ($event): void {
                    $query->where('created_at', $event->created_at)->where('id', '<', $event->id);
                });
        })
            ->where(function ($query) use ($assetId): void {
                $query->where(function ($query) use ($assetId): void {
                    $query->where('entity_type', Asset::class)->where('entity_id', $assetId);
                })->orWhere('payload->asset_id', $assetId);
            })->where('status', '<>', 'synced')->exists()) {
            $this->release(10);

            return;
        }

        $event->update(['status' => 'processing', 'attempts' => $event->attempts + 1]);
        $service->sync($event->entity_type, $event->payload);
        $event->update(['status' => 'synced', 'processed_at' => now(), 'last_error' => null]);
    }

    public function failed(Throwable $exception): void
    {
        SyncEvent::whereKey($this->syncEventId)->update([
            'status' => 'failed',
            'last_error' => mb_substr($exception->getMessage(), 0, 2000),
        ]);
    }
}
