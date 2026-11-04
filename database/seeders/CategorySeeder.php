<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        foreach (['ICT Equipment', 'Furniture', 'Consumable'] as $name) {
            Category::firstOrCreate(['name' => $name]);
        }
    }
}
