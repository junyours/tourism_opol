<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Runs the whole stress-test data load in the right order:
 *   1. 2,000 fake tourist accounts (with password)
 *   2. 100,000 visits (60% from tourist accounts, 40% guests)
 *
 * Run: php artisan db:seed --class=StressTestSeeder --force
 */
class StressTestSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            FakeTouristSeeder::class,
            VisitHistorySeeder::class,
        ]);
    }
}
