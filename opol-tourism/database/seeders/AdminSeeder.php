<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('profiles')->insert([
            'id'             => Str::uuid(),
            'full_name'      => 'Opol Tourism Office',
            'email'          => 'Opol.Tourism.Office@gmail.com',
            'password'       => Hash::make('@dmin_Tourism_Office'),
            'role'           => 'admin',
            'is_active'      => true,
            'is_archived'    => false,
            'email_verified' => true,
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);
    }
}