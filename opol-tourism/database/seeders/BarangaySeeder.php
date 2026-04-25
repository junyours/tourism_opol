<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BarangaySeeder extends Seeder
{
    public function run(): void
    {
        $barangays = [
            ['id' => 1,  'name' => 'Awang',         'is_active' => true, 'display_order' => 1],
            ['id' => 2,  'name' => 'Bagocboc',       'is_active' => true, 'display_order' => 2],
            ['id' => 3,  'name' => 'Barra',          'is_active' => true, 'display_order' => 3],
            ['id' => 4,  'name' => 'Bonbon',         'is_active' => true, 'display_order' => 4],
            ['id' => 5,  'name' => 'Cauyonan',       'is_active' => true, 'display_order' => 5],
            ['id' => 6,  'name' => 'Igpit',          'is_active' => true, 'display_order' => 6],
            ['id' => 7,  'name' => 'Limonda',        'is_active' => true, 'display_order' => 7],
            ['id' => 8,  'name' => 'Luyong Bonbon',  'is_active' => true, 'display_order' => 8],
            ['id' => 9,  'name' => 'Malanang',       'is_active' => true, 'display_order' => 9],
            ['id' => 10, 'name' => 'Nangcaon',       'is_active' => true, 'display_order' => 10],
            ['id' => 11, 'name' => 'Patag',          'is_active' => true, 'display_order' => 11],
            ['id' => 12, 'name' => 'Poblacion',      'is_active' => true, 'display_order' => 12],
            ['id' => 13, 'name' => 'Taboc',          'is_active' => true, 'display_order' => 13],
            ['id' => 14, 'name' => 'Tingalan',       'is_active' => true, 'display_order' => 14],
        ];

        foreach ($barangays as $barangay) {
            DB::table('barangays')->insert([
                'id'            => $barangay['id'],
                'name'          => $barangay['name'],
                'is_active'     => $barangay['is_active'],
                'display_order' => $barangay['display_order'],
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);
        }
    }
}