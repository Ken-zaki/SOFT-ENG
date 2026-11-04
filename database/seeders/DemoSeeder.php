<?php

namespace Database\Seeders;

use App\Models\Asset;
use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder is disabled in production.');
        }

        $user = User::query()->first() ?? User::factory()->create();
        $category = Category::firstOrCreate(['name' => 'Demo Equipment'], ['created_by' => $user->id]);

        foreach ([
            ['asset_code' => 'DEMO-001', 'name' => 'Demo Laptop'],
            ['asset_code' => 'DEMO-002', 'name' => 'Demo Projector'],
            ['asset_code' => 'DEMO-003', 'name' => 'Demo Camera'],
        ] as $asset) {
            Asset::firstOrCreate(
                ['asset_code' => $asset['asset_code']],
                $asset + ['category_id' => $category->id, 'created_by' => $user->id],
            );
        }
    }
}
