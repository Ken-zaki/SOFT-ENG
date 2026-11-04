<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OfflineGroundworkTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_supplied_asset_and_transaction_ids_are_preserved_and_replays_are_safe(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $category = Category::create(['name' => 'Offline ICT']);
        Sanctum::actingAs($admin);
        $assetId = (string) Str::uuid();
        $transactionId = (string) Str::uuid();

        $asset = $this->postJson('/api/assets', [
            'id' => $assetId,
            'asset_code' => 'OFFLINE-001',
            'name' => 'Offline laptop',
            'category_id' => $category->id,
            'total_quantity' => 2,
        ])->assertCreated()->json();

        $payload = [
            'id' => $transactionId,
            'asset_id' => $assetId,
            'type' => 'borrow',
            'quantity' => 1,
            'idempotency_key' => 'offline-borrow-001',
        ];
        $this->postJson('/api/transactions', $payload)->assertCreated();
        $this->postJson('/api/transactions', $payload)->assertOk();

        $this->assertSame($assetId, $asset['id']);
        $this->assertDatabaseCount('transactions', 2);
        $this->assertDatabaseCount('sync_events', 4);
    }

    public function test_conflicting_replay_is_rejected_and_returns_can_reference_a_borrow(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $category = Category::create(['name' => 'Offline Furniture']);
        $asset = Asset::create(['asset_code' => 'OFFLINE-002', 'name' => 'Offline chair', 'category_id' => $category->id, 'created_by' => $admin->id, 'total_quantity' => 2]);
        Sanctum::actingAs($admin);

        $borrow = $this->postJson('/api/transactions', [
            'asset_id' => $asset->id,
            'type' => 'borrow',
            'quantity' => 1,
            'idempotency_key' => 'offline-borrow-002',
        ])->assertCreated()->json();

        $this->postJson('/api/transactions', [
            'asset_id' => $asset->id,
            'type' => 'borrow',
            'quantity' => 2,
            'idempotency_key' => 'offline-borrow-002',
        ])->assertConflict()->assertJsonPath('code', 'idempotency_conflict');

        $this->postJson('/api/transactions', [
            'asset_id' => $asset->id,
            'type' => 'return',
            'quantity' => 1,
            'borrow_transaction_id' => $borrow['id'],
            'idempotency_key' => 'offline-return-002',
        ])->assertCreated();
    }

    public function test_occurred_at_is_bounded_and_snapshot_includes_sync_data(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $category = Category::create(['name' => 'Offline Consumable']);
        $asset = Asset::create(['asset_code' => 'OFFLINE-003', 'name' => 'Offline paper', 'category_id' => $category->id, 'created_by' => $admin->id]);
        Sanctum::actingAs($admin);

        $this->postJson('/api/transactions', [
            'asset_id' => $asset->id,
            'type' => 'issue',
            'quantity' => 1,
            'occurred_at' => now()->addMinutes(6)->toISOString(),
        ])->assertUnprocessable();

        $this->postJson('/api/transactions', [
            'asset_id' => $asset->id,
            'type' => 'issue',
            'quantity' => 1,
            'occurred_at' => now()->subDays(31)->toISOString(),
        ])->assertUnprocessable();

        $this->getJson('/api/sync/snapshot')
            ->assertOk()
            ->assertJsonStructure(['categories', 'assets', 'open_borrows', 'damaged', 'maintenance', 'recent_transactions', 'server_time', 'user']);
    }

    public function test_disabled_users_are_rejected_even_with_an_existing_token(): void
    {
        $user = User::factory()->create(['active' => false]);
        Sanctum::actingAs($user);

        $this->getJson('/api/me')->assertUnauthorized();
    }
}
