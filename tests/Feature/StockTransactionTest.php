<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StockTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_qr_token_survives_update_and_client_token_is_ignored(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $category = Category::create(['name' => 'ICT Equipment']);
        $asset = Asset::create(['asset_code' => 'LEGACY-001', 'name' => 'Legacy asset', 'category_id' => $category->id, 'created_by' => $admin->id]);
        $asset->qr_token = str_repeat('legacy-token-', 4);
        $asset->save();
        Sanctum::actingAs($admin);

        $this->putJson('/api/assets/'.$asset->id, [
            'name' => 'Updated legacy asset',
            'category_id' => $category->id,
            'location' => 'Store room',
            'description' => 'Updated',
            'status' => 'available',
            'qr_token' => 'invalid-client-token',
        ])->assertOk();

        $this->assertDatabaseHas('assets', ['id' => $asset->id, 'qr_token' => $asset->qr_token]);
        $this->getJson('/api/scan/'.$asset->qr_token)->assertOk();
    }

    public function test_receive_and_adjust_preserve_stock_invariant(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff']);
        $category = Category::create(['name' => 'Furniture']);
        $asset = Asset::create(['asset_code' => 'STOCK-001', 'name' => 'Chairs', 'category_id' => $category->id, 'created_by' => $admin->id, 'total_quantity' => 5]);

        Sanctum::actingAs($staff);
        $this->postJson('/api/transactions', [
            'asset_id' => $asset->id,
            'type' => 'receive',
            'quantity' => 3,
            'destination' => 'Supplier A',
            'notes' => 'New delivery',
            'idempotency_key' => 'receive-stock-001',
        ])->assertCreated();

        $this->assertDatabaseHas('assets', ['id' => $asset->id, 'total_quantity' => 8, 'available_quantity' => 8]);
        $this->postJson('/api/transactions', [
            'asset_id' => $asset->id,
            'type' => 'borrow',
            'quantity' => 2,
            'idempotency_key' => 'borrow-stock-001',
        ])->assertCreated();

        Sanctum::actingAs($admin);
        $this->postJson('/api/transactions', [
            'asset_id' => $asset->id,
            'type' => 'adjust',
            'direction' => 'decrease',
            'quantity' => 1,
            'notes' => 'Count correction',
            'idempotency_key' => 'adjust-stock-001',
        ])->assertCreated();
        $this->assertDatabaseHas('assets', ['id' => $asset->id, 'total_quantity' => 7, 'available_quantity' => 5, 'borrowed_quantity' => 2]);

        $this->postJson('/api/transactions', [
            'asset_id' => $asset->id,
            'type' => 'adjust',
            'direction' => 'decrease',
            'quantity' => 6,
            'notes' => 'Too much',
        ])->assertStatus(422);
        $this->assertDatabaseHas('assets', ['id' => $asset->id, 'total_quantity' => 7, 'available_quantity' => 5, 'borrowed_quantity' => 2]);
    }

    public function test_adjust_requires_reason_admin_and_idempotency_prevents_double_receive(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff']);
        $category = Category::create(['name' => 'Consumable']);
        $asset = Asset::create(['asset_code' => 'STOCK-002', 'name' => 'Paper', 'category_id' => $category->id, 'created_by' => $admin->id, 'total_quantity' => 2]);

        Sanctum::actingAs($staff);
        $this->postJson('/api/transactions', ['asset_id' => $asset->id, 'type' => 'adjust', 'direction' => 'increase', 'quantity' => 1, 'notes' => 'Staff attempt'])->assertForbidden();
        $this->postJson('/api/transactions', ['asset_id' => $asset->id, 'type' => 'receive', 'quantity' => 2, 'idempotency_key' => 'receive-stock-002'])->assertCreated();
        $this->postJson('/api/transactions', ['asset_id' => $asset->id, 'type' => 'receive', 'quantity' => 2, 'idempotency_key' => 'receive-stock-002'])->assertOk();
        $this->assertDatabaseHas('assets', ['id' => $asset->id, 'total_quantity' => 4, 'available_quantity' => 4]);

        Sanctum::actingAs($admin);
        $this->postJson('/api/transactions', ['asset_id' => $asset->id, 'type' => 'adjust', 'direction' => 'increase', 'quantity' => 1])->assertUnprocessable()->assertJsonValidationErrors('notes');
    }
}
