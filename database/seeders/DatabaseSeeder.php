<?php

namespace Database\Seeders;

use App\Models\Car;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::factory()
            ->create(['is_admin' => true]);

        User::factory()
            ->count(2)
            ->create();

        Car::factory()
            ->count(10)
            ->create(['by_user_id' => 1]);

        Car::factory()
            ->count(10)
            ->create(['by_user_id' => 2]);
    }
}
