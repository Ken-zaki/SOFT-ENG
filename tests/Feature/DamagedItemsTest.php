<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DamagedItemsTest extends TestCase
{
    use RefreshDatabase;

    public function test_partial_damaged_return_and_damage_actions_preserve_invariant(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff']);
        $category = Category::create(['name' => 'ICT Equipment']);
        $asset = Asset::create(['asset_code' => 'DAMAGE-001', 'name' => 'Damaged projector', 'category_id' => $category->id, 'created_by' => $admin->id, 'total_quantity' => 5]);
        Sanctum::actingAs($admin);

        $this->postJson('/api/transactions', ['asset_id' => $asset->id, 'type' => 'borrow', 'quantity' => 3, 'idempotency_key' => 'damage-borrow'])->assertCreated();
        $this->postJson('/api/transactions', ['asset_id' => $asset->id, 'type' => 'return', 'quantity' => 3, 'damaged_quantity' => 1, 'notes' => 'Cracked lens', 'idempotency_key' => 'damage-return'])->assertCreated();
        $this->assertDatabaseHas('assets', ['id' => $asset->id, 'available_quantity' => 4, 'borrowed_quantity' => 0, 'damaged_quantity' => 1]);

        Sanctum::actingAs($staff);
        $this->postJson('/api/transactions', ['asset_id' => $asset->id, 'type' => 'send_to_repair', 'quantity' => 1, 'notes' => 'Repair ticket', 'idempotency_key' => 'damage-repair'])->assertCreated();
        $this->assertDatabaseHas('assets', ['id' => $asset->id, 'maintenance_quantity' => 1, 'damaged_quantity' => 0]);
        $this->postJson('/api/transactions', ['asset_id' => $asset->id, 'type' => 'mark_repaired', 'source_state' => 'maintenance', 'quantity' => 1, 'notes' => 'Repaired', 'idempotency_key' => 'damage-repaired'])->assertCreated();

        Sanctum::actingAs($admin);
        $this->postJson('/api/transactions', ['asset_id' => $asset->id, 'type' => 'borrow', 'quantity' => 1, 'idempotency_key' => 'damage-borrow-2'])->assertCreated();
        $this->postJson('/api/transactions', ['asset_id' => $asset->id, 'type' => 'return', 'quantity' => 1, 'damaged_quantity' => 1, 'notes' => 'Broken again', 'idempotency_key' => 'damage-return-2'])->assertCreated();
        $this->postJson('/api/transactions', ['asset_id' => $asset->id, 'type' => 'write_off', 'quantity' => 1, 'notes' => 'Beyond repair', 'idempotency_key' => 'damage-writeoff'])->assertCreated();

        $asset->refresh();
        $this->assertSame(4, $asset->total_quantity);
        $this->assertSame($asset->total_quantity, $asset->available_quantity + $asset->borrowed_quantity + $asset->maintenance_quantity + $asset->damaged_quantity);
    }

    public function test_damage_validation_permissions_idempotency_and_endpoint(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff']);
        $category = Category::create(['name' => 'Furniture']);
        $asset = Asset::create(['asset_code' => 'DAMAGE-002', 'name' => 'Damaged chair', 'category_id' => $category->id, 'created_by' => $admin->id, 'total_quantity' => 2]);
        Sanctum::actingAs($admin);

        $this->postJson('/api/transactions', ['asset_id' => $asset->id, 'type' => 'borrow', 'quantity' => 1, 'idempotency_key' => 'damage-borrow-3'])->assertCreated();
        $this->postJson('/api/transactions', ['asset_id' => $asset->id, 'type' => 'return', 'quantity' => 1, 'damaged_quantity' => 2, 'notes' => 'Invalid', 'idempotency_key' => 'damage-invalid-return'])->assertUnprocessable();
        $this->postJson('/api/transactions', ['asset_id' => $asset->id, 'type' => 'return', 'quantity' => 1, 'damaged_quantity' => 1, 'notes' => 'Damaged', 'idempotency_key' => 'damage-return-3'])->assertCreated();

        Sanctum::actingAs($staff);
        $this->postJson('/api/transactions', ['asset_id' => $asset->id, 'type' => 'write_off', 'quantity' => 1, 'notes' => 'Blocked'])->assertForbidden();
        $this->postJson('/api/transactions', ['asset_id' => $asset->id, 'type' => 'send_to_repair', 'quantity' => 2, 'notes' => 'Too many'])->assertUnprocessable();
        $this->postJson('/api/transactions', ['asset_id' => $asset->id, 'type' => 'send_to_repair', 'quantity' => 1, 'notes' => 'Repair', 'idempotency_key' => 'damage-repair-2'])->assertCreated();
        $this->postJson('/api/transactions', ['asset_id' => $asset->id, 'type' => 'send_to_repair', 'quantity' => 1, 'notes' => 'Repair', 'idempotency_key' => 'damage-repair-2'])->assertOk();

        $this->getJson('/api/damaged-items')->assertOk()->assertJsonPath('data', []);
        $asset->refresh();
        $this->assertSame($asset->total_quantity, $asset->available_quantity + $asset->borrowed_quantity + $asset->maintenance_quantity + $asset->damaged_quantity);
    }
}
