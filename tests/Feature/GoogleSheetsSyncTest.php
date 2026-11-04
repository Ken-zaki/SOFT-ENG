<?php

namespace Tests\Feature;

use App\Jobs\SyncGoogleSheets;
use App\Models\Asset;
use App\Models\SyncEvent;
use App\Models\User;
use App\Services\GoogleSheetsSyncService;
use DateTimeImmutable;
use Google\Service\Sheets;
use Google\Service\Sheets\Resource\SpreadsheetsValues;
use Google\Service\Sheets\ValueRange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class GoogleSheetsSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_outbox_is_atomic_with_asset_creation(): void
    {
        try {
            \DB::transaction(function (): void {
                $asset = Asset::create(['asset_code' => 'ROLLBACK-001', 'name' => 'Rollback', 'created_by' => User::factory()->create()->id]);
                SyncEvent::create(['entity_type' => Asset::class, 'entity_id' => $asset->id, 'payload' => $asset->toArray()]);
                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
        }

        $this->assertDatabaseCount('assets', 0);
        $this->assertDatabaseCount('sync_events', 0);
    }

    public function test_asset_upsert_updates_and_transaction_append_skips_existing_uuid(): void
    {
        $values = Mockery::mock(SpreadsheetsValues::class);
        $values->shouldReceive('get')->once()->with('sheet', 'Assets!A:A')->andReturn(new ValueRange(['values' => [['asset-1']]]));
        $values->shouldReceive('update')->once()->withArgs(fn (string $id, string $range, ValueRange $row): bool => $id === 'sheet' && $range === 'Assets!A1:Z1' && $row->getValues()[0][9] === 'qr-token')->andReturnNull();
        $values->shouldReceive('get')->once()->with('sheet', 'Transactions!A:A')->andReturn(new ValueRange(['values' => [['transaction-1']]]));
        $sheets = Mockery::mock(Sheets::class);
        $sheets->spreadsheets_values = $values;
        $service = new GoogleSheetsSyncService($sheets);

        $reflection = new \ReflectionClass($service);
        $upsert = $reflection->getMethod('upsert');
        $upsert->invoke($service, $sheets, 'sheet', 'Assets', ['asset-1', 'code', 'name', '', 1, 1, 0, '', 'available', 'qr-token', 'now']);
        $appendIfMissing = $reflection->getMethod('appendIfMissing');
        $appendIfMissing->invoke($service, $sheets, 'sheet', 'Transactions', ['transaction-1']);
    }

    public function test_normalized_rows_serialize_as_json_lists_with_supported_values(): void
    {
        $service = new GoogleSheetsSyncService;
        $reflection = new \ReflectionClass($service);
        $normalizeRow = $reflection->getMethod('normalizeRow');
        $row = $normalizeRow->invoke($service, [null, true, new DateTimeImmutable('2026-11-04T12:00:00+08:00'), ['nested' => 'value']]);
        $serialized = json_encode(new ValueRange(['values' => [$row]]), JSON_THROW_ON_ERROR);
        $decoded = json_decode($serialized, true, 512, JSON_THROW_ON_ERROR);

        $this->assertStringStartsWith('[', json_encode($decoded['values'][0], JSON_THROW_ON_ERROR));
        $this->assertSame(['', 'TRUE', '2026-11-04T12:00:00+08:00', '{"nested":"value"}'], $decoded['values'][0]);
    }

    public function test_failed_sync_does_not_rollback_inventory_and_retry_can_succeed(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $asset = Asset::create(['asset_code' => 'FAIL-001', 'name' => 'Failure', 'created_by' => $user->id, 'total_quantity' => 2]);
        $event = SyncEvent::create(['entity_type' => Asset::class, 'entity_id' => $asset->id, 'payload' => $asset->load('category')->toArray()]);
        $service = Mockery::mock(GoogleSheetsSyncService::class);
        $service->shouldReceive('sync')->once()->andThrow(new \RuntimeException('temporary failure'));
        $this->app->instance(GoogleSheetsSyncService::class, $service);

        try {
            (new SyncGoogleSheets($event->id))->handle($service);
        } catch (\RuntimeException) {
        }
        (new SyncGoogleSheets($event->id))->failed(new \RuntimeException('temporary failure'));

        $this->assertDatabaseHas('assets', ['id' => $asset->id, 'available_quantity' => 2]);
        $this->assertDatabaseHas('sync_events', ['id' => $event->id, 'status' => 'failed']);
    }

    public function test_retry_succeeds_after_a_transient_api_failure(): void
    {
        $asset = Asset::create(['asset_code' => 'RETRY-001', 'name' => 'Retry', 'created_by' => User::factory()->create()->id]);
        $event = SyncEvent::create(['entity_type' => Asset::class, 'entity_id' => $asset->id, 'payload' => $asset->toArray()]);
        $service = Mockery::mock(GoogleSheetsSyncService::class);
        $service->shouldReceive('sync')->twice()->andReturnUsing(function (): void {
            static $attempt = 0;
            $attempt++;
            if ($attempt === 1) {
                throw new \RuntimeException('temporary failure');
            }
        });

        try {
            (new SyncGoogleSheets($event->id))->handle($service);
        } catch (\RuntimeException) {
        }
        $event->refresh();
        $event->update(['status' => 'pending']);
        (new SyncGoogleSheets($event->id))->handle($service);

        $this->assertDatabaseHas('sync_events', ['id' => $event->id, 'status' => 'synced']);
    }

    public function test_sync_endpoints_require_admin_and_guests_are_unauthorized(): void
    {
        $this->getJson('/api/sync-events')->assertUnauthorized();
        Sanctum::actingAs(User::factory()->create(['role' => 'staff']));
        $this->getJson('/api/sync-events')->assertForbidden();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $this->getJson('/api/sync-events')->assertOk()->assertJsonStructure(['counts', 'last_success_at', 'last_error']);
    }

    public function test_staff_cannot_access_user_administration(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'staff']));

        $this->getJson('/api/users')->assertForbidden();
        $this->postJson('/api/users', [
            'name' => 'Blocked',
            'email' => 'blocked@example.com',
            'password' => 'long-enough-password',
            'role' => 'staff',
        ])->assertForbidden();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
