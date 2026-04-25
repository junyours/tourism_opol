<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            BarangaySeeder::class,  // first — profiles has barangay_id FK
            CategorySeeder::class,  // second — products/services/spots have category_id FK
            AdminSeeder::class,     // last — depends on barangays
        ]);
    }
}