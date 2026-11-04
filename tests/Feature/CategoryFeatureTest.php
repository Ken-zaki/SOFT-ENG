<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Category;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CategoryFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_seeder_is_idempotent(): void
    {
        $this->seed(CategorySeeder::class);
        $this->seed(CategorySeeder::class);

        $this->assertDatabaseCount('categories', 3);
    }

    public function test_staff_can_read_but_cannot_manage_categories(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'staff']));

        $this->getJson('/api/categories')->assertOk();
        $this->postJson('/api/categories', ['name' => 'Blocked'])->assertForbidden();
        $this->deleteJson('/api/categories/'.Category::create(['name' => 'Delete me'])->id)->assertForbidden();
    }

    public function test_admin_can_manage_categories_and_cannot_delete_one_with_assets(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin);
        $category = $this->postJson('/api/categories', ['name' => 'New category'])->assertCreated()->json();
        $this->putJson('/api/categories/'.$category['id'], ['name' => 'Renamed category'])->assertOk();
        $asset = Asset::create(['asset_code' => 'CAT-001', 'name' => 'Assigned', 'category_id' => $category['id'], 'created_by' => $admin->id]);

        $this->deleteJson('/api/categories/'.$category['id'])->assertStatus(422)->assertJsonPath('message', 'This category has 1 items. Move or remove them first.');
        $this->assertDatabaseHas('assets', ['id' => $asset->id, 'category_id' => $category['id']]);
    }

    public function test_admin_can_rename_and_delete_empty_categories_and_rename_queues_sheets_sync(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin);
        $category = Category::create(['name' => 'Old name']);

        $this->putJson('/api/categories/'.$category->id, ['name' => '  New name  '])
            ->assertOk()
            ->assertJsonPath('name', 'New name');
        $this->assertDatabaseHas('categories', ['id' => $category->id, 'name' => 'New name']);
        $this->assertDatabaseHas('sync_events', ['entity_type' => Category::class, 'entity_id' => $category->id]);

        $this->deleteJson('/api/categories/'.$category->id)->assertOk();
        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    }

    public function test_category_names_are_case_insensitive_and_staff_cannot_rename_or_delete(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $category = Category::create(['name' => 'Existing']);
        Sanctum::actingAs($admin);

        $this->postJson('/api/categories', ['name' => ' existing '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        Sanctum::actingAs(User::factory()->create(['role' => 'staff']));
        $this->putJson('/api/categories/'.$category->id, ['name' => 'Blocked'])->assertForbidden();
        $this->deleteJson('/api/categories/'.$category->id)->assertForbidden();
    }

    public function test_asset_creation_requires_an_existing_category(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $this->postJson('/api/assets', ['asset_code' => 'CAT-002', 'name' => 'Missing category'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('category_id');
    }

    public function test_consumables_can_only_be_issued_and_reduce_available_stock(): void
    {
        Queue::fake();
        $user = User::factory()->create(['role' => 'admin']);
        $category = Category::create(['name' => 'Consumable']);
        $asset = Asset::create(['asset_code' => 'CONS-001', 'name' => 'Paper', 'category_id' => $category->id, 'created_by' => $user->id, 'total_quantity' => 5]);
        Sanctum::actingAs($user);

        $this->postJson('/api/transactions', ['asset_id' => $asset->id, 'type' => 'borrow', 'quantity' => 1])->assertUnprocessable();
        $this->postJson('/api/transactions', ['asset_id' => $asset->id, 'type' => 'issue', 'quantity' => 2])->assertCreated();

        $this->assertDatabaseHas('assets', ['id' => $asset->id, 'available_quantity' => 3, 'total_quantity' => 3]);
    }
}
