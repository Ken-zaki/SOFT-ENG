<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuditLogUuidTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_logs_support_uuid_and_integer_auditable_ids(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $category = Category::create(['name' => 'Audit category', 'created_by' => $user->id]);
        $asset = Asset::create(['asset_code' => 'AUDIT-001', 'name' => 'Audit asset', 'category_id' => $category->id, 'created_by' => $user->id]);
        $transaction = Transaction::create([
            'asset_id' => $asset->id,
            'user_id' => $user->id,
            'processed_by' => $user->id,
            'type' => 'receive',
            'quantity' => 1,
            'idempotency_key' => 'audit-transaction-001',
        ]);

        foreach ([
            [$asset, $asset->id],
            [$transaction, $transaction->id],
            [$category, $category->id],
            [$user, (string) $user->id],
        ] as [$auditable, $auditableId]) {
            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'regression_test',
                'auditable_type' => $auditable::class,
                'auditable_id' => $auditableId,
            ]);
        }

        $this->assertSame(4, AuditLog::where('action', 'regression_test')->count());
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => Asset::class, 'auditable_id' => $asset->id]);
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => Transaction::class, 'auditable_id' => $transaction->id]);
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => Category::class, 'auditable_id' => $category->id]);
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => User::class, 'auditable_id' => (string) $user->id]);
    }

    public function test_receive_and_adjust_write_audits_and_preserve_inventory_consistency(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $category = Category::create(['name' => 'Stock audit category']);
        $asset = Asset::create([
            'asset_code' => 'AUDIT-002',
            'name' => 'Stock audit asset',
            'category_id' => $category->id,
            'created_by' => $admin->id,
            'total_quantity' => 2,
        ]);
        Sanctum::actingAs($admin);

        $this->postJson('/api/transactions', [
            'asset_id' => $asset->id,
            'type' => 'receive',
            'quantity' => 3,
            'notes' => 'Delivery',
            'idempotency_key' => 'audit-receive-002',
        ])->assertCreated();
        $this->postJson('/api/transactions', [
            'asset_id' => $asset->id,
            'type' => 'adjust',
            'direction' => 'decrease',
            'quantity' => 1,
            'notes' => 'Count correction',
            'idempotency_key' => 'audit-adjust-002',
        ])->assertCreated();

        $asset->refresh();
        $this->assertSame(
            $asset->total_quantity,
            $asset->available_quantity + $asset->borrowed_quantity + $asset->maintenance_quantity + $asset->damaged_quantity
        );
        $this->assertSame(2, Transaction::where('asset_id', $asset->id)->count());
        $this->assertSame(2, AuditLog::where('auditable_type', Asset::class)->where('auditable_id', $asset->id)->count());
    }
}
