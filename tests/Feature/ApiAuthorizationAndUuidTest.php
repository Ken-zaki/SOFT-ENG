<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Category;
use App\Models\SyncEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiAuthorizationAndUuidTest extends TestCase
{
    use RefreshDatabase;

    public function test_uuid_asset_and_category_endpoints_return_expected_shapes(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin);
        $category = Category::create(['name' => 'ICT Equipment']);
        $asset = Asset::create(['asset_code' => 'API-001', 'name' => 'API Asset', 'category_id' => $category->id, 'created_by' => $admin->id]);

        $this->getJson('/api/categories')->assertOk()->assertJsonPath('0.id', $category->id);
        $this->getJson('/api/assets/'.$asset->id)->assertOk()->assertJsonPath('id', $asset->id)->assertJsonPath('category_id', $category->id);
        $this->getJson('/api/scan/'.$asset->qr_token)->assertOk()->assertJsonPath('qr_token', $asset->qr_token);
        $this->postJson('/api/assets', ['asset_code' => 'API-002', 'name' => 'Created', 'category_id' => $category->id])->assertCreated()->assertJsonPath('category_id', $category->id);
    }

    public function test_guests_staff_and_admin_have_expected_management_access(): void
    {
        Queue::fake();
        $category = Category::create(['name' => 'Furniture']);
        $staff = User::factory()->create(['role' => 'staff']);
        $admin = User::factory()->create(['role' => 'admin']);
        $asset = Asset::create(['asset_code' => 'API-003', 'name' => 'Protected', 'category_id' => $category->id, 'created_by' => $admin->id]);

        $this->postJson('/api/register')->assertNotFound();
        $this->getJson('/api/categories')->assertUnauthorized();

        Sanctum::actingAs($staff);
        $this->postJson('/api/categories', ['name' => 'Staff category'])->assertForbidden();
        $this->putJson('/api/categories/'.$category->id, ['name' => 'Staff rename'])->assertForbidden();
        $this->deleteJson('/api/categories/'.$category->id)->assertForbidden();
        $this->getJson('/api/users')->assertForbidden();
        $this->postJson('/api/users', ['name' => 'Staff', 'email' => 'staff2@example.com', 'password' => 'long-enough-password', 'role' => 'staff'])->assertForbidden();
        $this->putJson('/api/users/'.$admin->id, ['name' => 'Blocked'])->assertForbidden();
        $this->deleteJson('/api/users/'.$admin->id)->assertForbidden();
        $this->getJson('/api/sync-events')->assertForbidden();
        $this->getJson('/api/sync-events/failed')->assertForbidden();
        $this->deleteJson('/api/assets/'.$asset->id)->assertForbidden();

        Sanctum::actingAs($admin);
        $this->postJson('/api/categories', ['name' => 'Admin category'])->assertCreated();
        $this->putJson('/api/categories/'.$category->id, ['name' => 'Admin rename'])->assertOk();
        $this->getJson('/api/users')->assertOk();
        $this->postJson('/api/users', ['name' => 'New staff', 'email' => 'newstaff@example.com', 'password' => 'long-enough-password', 'role' => 'staff'])->assertCreated();
        $this->putJson('/api/users/'.$admin->id, ['name' => 'Admin renamed'])->assertOk();
        $this->deleteJson('/api/users/'.$admin->id)->assertOk();
        $this->getJson('/api/sync-events')->assertOk();
        $this->getJson('/api/sync-events/failed')->assertOk();
        $event = SyncEvent::create(['entity_type' => Asset::class, 'entity_id' => $asset->id, 'payload' => $asset->toArray()]);
        $this->postJson('/api/sync-events/'.$event->id.'/retry')->assertOk();
        $this->postJson('/api/sync-events/retry-all')->assertOk();
        $this->postJson('/api/sync-events/resync-assets')->assertOk();
        $this->deleteJson('/api/assets/'.$asset->id)->assertOk();
    }
}
