<?php

namespace Database\Seeders;

use App\Models\Ingredient;
use Illuminate\Database\Seeder;

class CafeDemoSeeder extends Seeder
{
    public function run(): void
    {
        Ingredient::query()->updateOrCreate(
            ['name' => 'Susu UHT'],
            [
                'base_unit' => 'ml',
                'stock' => 300,
                'minimum_stock' => 0,
            ]
        );
    }
}
