<?php

namespace Tests\Feature;

use App\Jobs\SyncGoogleSheets;
use App\Models\Asset;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InventoryWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_assets_get_permanent_qr_tokens_and_bulk_transactions_are_accounted_for(): void
    {
        Queue::fake();
        $user = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($user);
        $category = Category::create(['name' => 'ICT Equipment']);

        $asset = $this->postJson('/api/assets', [
            'asset_code' => 'LAP-001',
            'name' => 'Laptop',
            'category_id' => $category->id,
            'total_quantity' => 5,
        ])->assertCreated()->json();

        $this->assertNotEmpty($asset['qr_token']);
        $this->assertSame(5, $asset['available_quantity']);

        $this->postJson('/api/transactions', [
            'asset_id' => $asset['id'],
            'type' => 'borrow',
            'quantity' => 2,
            'idempotency_key' => 'borrow-lap-001',
        ])->assertCreated();

        $this->assertDatabaseHas('assets', [
            'id' => $asset['id'],
            'available_quantity' => 3,
            'borrowed_quantity' => 2,
        ]);
        $this->getJson('/api/scan/'.$asset['qr_token'])
            ->assertOk()
            ->assertJsonPath('available_quantity', 3);

        Queue::assertPushed(SyncGoogleSheets::class);
    }

    public function test_borrowing_more_than_available_stock_is_rejected(): void
    {
        Queue::fake();
        $user = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($user);
        $asset = Asset::create([
            'asset_code' => 'LAP-002',
            'name' => 'Laptop',
            'created_by' => $user->id,
            'total_quantity' => 1,
        ]);

        $this->postJson('/api/transactions', [
            'asset_id' => $asset->id,
            'type' => 'borrow',
            'quantity' => 2,
        ])->assertStatus(422);
    }

    public function test_client_supplied_qr_token_is_validated_and_unique(): void
    {
        Queue::fake();
        $user = User::factory()->create(['role' => 'admin']);
        $category = Category::create(['name' => 'ICT Equipment']);
        Sanctum::actingAs($user);
        $token = 'A1b2C3d4E5f6G7h8I9j0K1';

        $this->postJson('/api/assets', ['asset_code' => 'QR-001', 'name' => 'Token asset', 'category_id' => $category->id, 'qr_token' => $token])->assertCreated();
        $this->postJson('/api/assets', ['asset_code' => 'QR-002', 'name' => 'Duplicate token', 'category_id' => $category->id, 'qr_token' => $token])->assertUnprocessable()->assertJsonValidationErrors('qr_token');
        $this->postJson('/api/assets', ['asset_code' => 'QR-003', 'name' => 'Invalid token', 'category_id' => $category->id, 'qr_token' => 'short'])->assertUnprocessable()->assertJsonValidationErrors('qr_token');
    }

    public function test_qr_token_does_not_change_on_asset_update(): void
    {
        Queue::fake();
        $user = User::factory()->create(['role' => 'admin']);
        $category = Category::create(['name' => 'ICT Equipment']);
        $asset = Asset::create(['asset_code' => 'QR-004', 'name' => 'Stable token', 'category_id' => $category->id, 'created_by' => $user->id]);
        $token = $asset->qr_token;
        Sanctum::actingAs($user);

        $this->putJson('/api/assets/'.$asset->id, ['asset_code' => 'QR-004', 'name' => 'Updated', 'category_id' => $category->id, 'qr_token' => 'B2c3D4e5F6g7H8i9J0k1L2'])->assertOk();

        $this->assertDatabaseHas('assets', ['id' => $asset->id, 'qr_token' => $token]);
    }
}
