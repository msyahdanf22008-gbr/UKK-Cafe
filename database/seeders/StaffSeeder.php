<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class StaffSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'manager@senja.test'],
            ['name' => 'Rani - Manajer', 'password' => Hash::make('manajer123'), 'role' => 'manager']
        );
        User::query()->updateOrCreate(
            ['email' => 'kasir@senja.test'],
            ['name' => 'Kasir Senja', 'password' => Hash::make('kasir123'), 'role' => 'cashier']
        );
    }
}
