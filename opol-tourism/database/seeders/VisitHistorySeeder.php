<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Stress-test seeder for `visit_history` (100,000 rows).
 *
 * Rules:
 *  - A registered tourist can visit the SAME attraction only ONCE per day
 *    (unique tourist_id + tourist_spot_id + date). Duplicates are re-rolled.
 *  - Default mix: 40% guest visits (tourist_id NULL, scanned_by =
 *    staff/provider/guide) and 60% visits from tourist accounts (the fake
 *    ones from FakeTouristSeeder plus any real tourists). Change GUEST_PERCENT to adjust.
 *  - Run FakeTouristSeeder first, or use StressTestSeeder which does both.
 *  - Visits are spread over the last DAYS_BACK days (default 365 = one year).
 *
 * Cleanup:
 *   DELETE FROM visit_history WHERE notes = 'stress-test';
 *
 * Run: php artisan db:seed --class=VisitHistorySeeder --force
 */
class VisitHistorySeeder extends Seeder
{
    private const TOTAL = 100000;
    private const CHUNK = 1000;
    private const GUEST_PERCENT = 40;   // 40% guests, 60% registered tourists (fake + real accounts)
    private const DAYS_BACK = 365;        // one year

    public function run(): void
    {
        DB::disableQueryLog();

        $spotIds = DB::table('tourist_attractions')
            ->where('is_active', 1)->where('is_archived', 0)
            ->pluck('id')->all();
        $touristIds = DB::table('profiles')->where('role', 'tourist')->pluck('id')->all();
        $scannerIds = DB::table('profiles')
            ->whereIn('role', ['barangay_staff', 'local_provider', 'tour_guide'])
            ->pluck('id')->all();

        if (empty($spotIds)) {
            $this->command->error('No active attractions found in tourist_attractions.');
            return;
        }

        $possible = count($touristIds) * count($spotIds) * self::DAYS_BACK;
        $needed = (int) (self::TOTAL * (100 - self::GUEST_PERCENT) / 100);
        if ($needed > 0 && $possible < $needed * 2) {
            $this->command->warn("Only $possible unique tourist/spot/day combinations for ~$needed registered visits. Extra visits will become guest visits.");
        }

        // Existing registered visits, so we never duplicate them
        $seen = [];
        foreach (DB::table('visit_history')->whereNotNull('tourist_id')
                     ->select('tourist_id', 'tourist_spot_id', 'visited_at')->cursor() as $v) {
            $seen[$v->tourist_id . '|' . $v->tourist_spot_id . '|' . substr($v->visited_at, 0, 10)] = true;
        }

        $origins = ['opol' => 55, 'misamis_oriental' => 20, 'other_province' => 15, 'foreign' => 10];
        $countries = ['Japan', 'Australia', 'USA', 'South Korea', 'France', 'Germany', 'Canada', 'China'];
        $visitTypes = ['solo' => 42, 'me_and_companions' => 41, 'others_only' => 17];
        $firstNames = ['Maria', 'Juan', 'Jose', 'Ana', 'Mark', 'John', 'Grace', 'Paul', 'Liza', 'Carlo',
                       'Rhea', 'Evan', 'Mika', 'Noel', 'Joy', 'Ken', 'Lea', 'Dan', 'Ella', 'Rico'];

        $created = 0;
        while ($created < self::TOTAL) {
            $rows = [];

            while (count($rows) < self::CHUNK && ($created + count($rows)) < self::TOTAL) {
                $makeGuest = empty($touristIds) || mt_rand(1, 100) <= self::GUEST_PERCENT;
                $origin = $this->weighted($origins);
                $country = $origin === 'foreign' ? $countries[array_rand($countries)] : null;
                $isMale = mt_rand(0, 1) === 1;

                if (!$makeGuest) {
                    // Find a tourist/spot/day combination that is not used yet
                    $found = false;
                    for ($try = 0; $try < 30; $try++) {
                        $touristId = $touristIds[array_rand($touristIds)];
                        $spotId = $this->pickSpot($spotIds);
                        $ts = $this->pickTimestamp();
                        $key = $touristId . '|' . $spotId . '|' . date('Y-m-d', $ts);
                        if (!isset($seen[$key])) {
                            $seen[$key] = true;
                            $found = true;
                            break;
                        }
                    }

                    if ($found) {
                        $visitedAt = date('Y-m-d H:i:s', $ts);
                        $rows[] = [
                            'id'               => (string) Str::uuid(),
                            'tourist_id'       => $touristId,
                            'tourist_spot_id'  => $spotId,
                            'visited_at'       => $visitedAt,
                            'check_in_method'  => 'qr_scan',
                            'duration_minutes' => null,
                            'latitude'         => null,
                            'longitude'        => null,
                            'notes'            => 'stress-test',
                            'sex'              => $isMale ? 'male' : 'female',
                            'origin'           => $origin,
                            'country'          => $country,
                            'companion_name'   => null,
                            'scanned_by'       => null,
                            'is_scanner'       => mt_rand(1, 100) <= 40 ? 1 : 0,
                            'visit_type'       => $this->weighted($visitTypes),
                            'created_at'       => $visitedAt,
                        ];
                        continue;
                    }
                    // Could not find a free combination: fall through and make a guest visit
                }

                // Guest visit (no tourist profile, so no one-per-day rule applies)
                $visitedAt = date('Y-m-d H:i:s', $this->pickTimestamp());
                $rows[] = [
                    'id'               => (string) Str::uuid(),
                    'tourist_id'       => null,
                    'tourist_spot_id'  => $this->pickSpot($spotIds),
                    'visited_at'       => $visitedAt,
                    'check_in_method'  => 'qr_scan',
                    'duration_minutes' => null,
                    'latitude'         => null,
                    'longitude'        => null,
                    'notes'            => 'stress-test',
                    'sex'              => $isMale ? 'Male' : 'Female',
                    'origin'           => $origin,
                    'country'          => $country,
                    'companion_name'   => $firstNames[array_rand($firstNames)],
                    'scanned_by'       => empty($scannerIds) ? null : $scannerIds[array_rand($scannerIds)],
                    'is_scanner'       => 0,
                    'visit_type'       => mt_rand(0, 1) ? 'me_and_companions' : 'others_only',
                    'created_at'       => $visitedAt,
                ];
            }

            DB::table('visit_history')->insert($rows);
            $created += count($rows);

            if ($this->command) {
                $this->command->getOutput()->write("\rInserted $created / " . self::TOTAL);
            }
        }

        if ($this->command) {
            $this->command->newLine();
            $this->command->info('Done. Seeded rows are tagged notes = stress-test.');
        }
    }

    /** Random timestamp within the last DAYS_BACK days (never in the future). Weekends slightly busier. */
    private function pickTimestamp(): int
    {
        $today = strtotime('today');
        for ($i = 0; $i < 2; $i++) {
            $offset = mt_rand(0, self::DAYS_BACK - 1);
            $dayStart = $today - ($offset * 86400);
            $maxSec = $offset === 0 ? max(0, time() - $dayStart) : 86399;
            $ts = $dayStart + mt_rand(0, $maxSec);
            // weekday: 50% chance to re-roll once, so weekends get more visits
            if ((int) date('N', $ts) >= 6 || mt_rand(0, 1) === 0) {
                break;
            }
        }
        return $ts;
    }

    /** 40% of visits go to the first 2 attractions, the rest are spread evenly. */
    private function pickSpot(array $spots): string
    {
        if (count($spots) > 2 && mt_rand(1, 100) <= 40) {
            return $spots[mt_rand(0, 1)];
        }
        return $spots[array_rand($spots)];
    }

    /** Pick a key from ['key' => weight, ...] by weight. */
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
