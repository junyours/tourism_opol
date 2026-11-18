<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Creates fake tourist accounts in `profiles` for stress testing.
 *
 * Login:  stress-tourist-0@example.com ... stress-tourist-1999@example.com
 * Names are random realistic names (emails keep the stress-tourist- prefix for cleanup)
 * Password: set in PASSWORD below
 *
 * Safe to run twice: it only creates the accounts that are missing.
 *
 * Cleanup (delete visits first, then profiles):
 *   DELETE FROM visit_history WHERE tourist_id IN
 *     (SELECT id FROM profiles WHERE email LIKE 'stress-tourist-%@example.com');
 *   DELETE FROM profiles WHERE email LIKE 'stress-tourist-%@example.com';
 *
 * Run: php artisan db:seed --class=FakeTouristSeeder --force
 */
class FakeTouristSeeder extends Seeder
{
    private const COUNT = 2000;
    private const PASSWORD = 'password123';   // change this, especially on the live server

    public function run(): void
    {
        DB::disableQueryLog();

        $existing = DB::table('profiles')
            ->where('email', 'like', 'stress-tourist-%@example.com')
            ->count();

        if ($existing >= self::COUNT) {
            $this->command->info("Already have $existing fake tourists. Nothing to do.");
            return;
        }

        $hash = Hash::make(self::PASSWORD); // hash ONCE, not 2,000 times
        $now = now();
        $origins = ['opol' => 55, 'misamis_oriental' => 20, 'other_province' => 15, 'foreign' => 10];
        $countries = ['Japan', 'Australia', 'USA', 'South Korea', 'France', 'Germany', 'Canada', 'China'];
        $firstNames = ['Maria', 'Juan', 'Jose', 'Ana', 'Mark', 'John', 'Grace', 'Paul', 'Liza', 'Carlo',
                       'Rhea', 'Evan', 'Mika', 'Noel', 'Joy', 'Ken', 'Lea', 'Dan', 'Ella', 'Rico',
                       'Angel', 'Patrick', 'Jasmine', 'Miguel', 'Katrina', 'Jerome', 'Sofia', 'Rey', 'Bea', 'Allan'];
        $lastNames = ['Santos', 'Reyes', 'Cruz', 'Bautista', 'Garcia', 'Mendoza', 'Torres', 'Flores', 'Ramos', 'Aquino',
                      'Villanueva', 'Castillo', 'Navarro', 'Domingo', 'Salazar', 'Pascual', 'Lim', 'Tan', 'Dela Cruz', 'Lopez'];

        $rows = [];
        for ($n = $existing; $n < self::COUNT; $n++) {
            $origin = $this->weighted($origins);
            $rows[] = [
                'id'             => (string) Str::uuid(),
                'email'          => "stress-tourist-$n@example.com",
                'password'       => $hash,
                'full_name'      => $firstNames[array_rand($firstNames)] . ' ' . $lastNames[array_rand($lastNames)],
                'role'           => 'tourist',
                'sex'            => mt_rand(0, 1) ? 'male' : 'female',
                'origin'         => $origin,
                'country'        => $origin === 'foreign' ? $countries[array_rand($countries)] : null,
                'email_verified' => 1,
                'created_at'     => $now,
                'updated_at'     => $now,
            ];
        }

        foreach (array_chunk($rows, 500) as $part) {
            DB::table('profiles')->insert($part);
        }

        $this->command->info('Created ' . count($rows) . ' fake tourists. Password: ' . self::PASSWORD);
    }

    private function weighted(array $weights): string
    {
        $r = mt_rand(1, array_sum($weights));
        foreach ($weights as $key => $w) {
            $r -= $w;
            if ($r <= 0) {
                return (string) $key;
            }
        }
        return (string) array_key_first($weights);
    }
}
