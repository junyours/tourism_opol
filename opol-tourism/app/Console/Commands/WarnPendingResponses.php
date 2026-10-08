<?php

namespace App\Console\Commands;

use App\Models\BookingServiceStatus;
use App\Models\Service;
use App\Models\TourGuideBooking;
use App\Support\Notify;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WarnPendingResponses extends Command
{
    protected $signature = 'bookings:warn-pending';

    protected $description = 'Warns a provider / guide once when a booking request has about 3 hours left before the 12-hour auto-cancel / auto-reject.';

    private const LIMIT_HOURS = 12;
    private const WARN_HOURS  = 3;

    public function handle(): int
    {
        $sent = 0;
        $warnFrom = now()->subHours(self::LIMIT_HOURS - self::WARN_HOURS);   // asked 9+ hours ago
        $limit    = now()->subHours(self::LIMIT_HOURS);                      // 12+ hours = already handled by the auto jobs

        try {
            // 1) Service-only: each provider with a still-pending service.
            $serviceOnly = TourGuideBooking::where('booking_type', 'service_only')
                ->where('status', 'pending')->where('is_archived', false)
                ->where('created_at', '<=', $warnFrom)->where('created_at', '>', $limit)
                ->get();

            foreach ($serviceOnly as $b) {
                $rows = BookingServiceStatus::where('booking_id', $b->id)->where('status', 'pending')->get();
                $sent += $this->warnProviders($b, $rows, Carbon::parse($b->created_at), 'cancelled');
            }

            // 2) Custom tour: the guide's part.
            $guides = TourGuideBooking::where('booking_type', 'custom')
                ->where('status', 'pending')->where('guide_status', 'pending')->where('is_archived', false)
                ->whereRaw('COALESCE(guide_requested_at, created_at) <= ?', [$warnFrom])
                ->whereRaw('COALESCE(guide_requested_at, created_at) > ?', [$limit])
                ->get();

            foreach ($guides as $b) {
                $start = Carbon::parse($b->guide_requested_at ?? $b->created_at);
                $sent += $this->once(
                    $b->tour_guide_id, $b->id, '⏳ Please respond',
                    'A custom tour request (' . Notify::when($b) . ') is waiting for your answer. It will be rejected automatically in about '
                    . $this->hoursLeft($start) . ' hour(s) if you do not respond.',
                    $start
                );
            }

            // 3) Custom tour: each provider's pending service.
            $customs = TourGuideBooking::where('booking_type', 'custom')
                ->whereIn('status', ['pending', 'accepted'])->where('is_archived', false)->get()->keyBy('id');

            if ($customs->isNotEmpty()) {
                $rows = BookingServiceStatus::whereIn('booking_id', $customs->keys())
                    ->where('status', 'pending')
                    ->where('updated_at', '<=', $warnFrom)->where('updated_at', '>', $limit)
                    ->get()->groupBy('booking_id');

                foreach ($rows as $bookingId => $group) {
                    $b = $customs->get($bookingId);
                    if (!$b) continue;
                    // each row has its own clock (its updated_at)
                    foreach ($group as $row) {
                        $sent += $this->warnProviders($b, collect([$row]), Carbon::parse($row->updated_at), 'rejected');
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('warn-pending failed: ' . $e->getMessage());
        }

        $this->info("Sent {$sent} warning(s).");
        return self::SUCCESS;
    }

    private function hoursLeft(Carbon $start): int
    {
        return max(1, (int) ceil(now()->diffInMinutes($start->copy()->addHours(self::LIMIT_HOURS), false) / 60));
    }

    private function warnProviders(TourGuideBooking $b, $rows, Carbon $start, string $outcome): int
    {
        if ($rows->isEmpty()) return 0;
        $sent = 0;
        $services = Service::whereIn('id', $rows->pluck('service_id'))->get();
        foreach ($services->groupBy('provider_id') as $providerId => $list) {
            if (!$providerId) continue;
            $sent += $this->once(
                $providerId, $b->id, '⏳ Please respond',
                $list->pluck('name')->implode(', ') . ' (' . Notify::when($b) . ') is waiting for your answer. It will be '
                . $outcome . ' automatically in about ' . $this->hoursLeft($start) . ' hour(s) if you do not respond.',
                $start
            );
        }
        return $sent;
    }

    // One warning per person per booking per waiting period (a resubmit starts a new period).
    private function once(?string $userId, string $bookingId, string $title, string $message, Carbon $since): int
    {
        if (!$userId) return 0;
        $exists = DB::table('notifications')
            ->where('user_id', $userId)->where('related_id', $bookingId)->where('title', $title)
            ->where('created_at', '>=', $since)->exists();
        if ($exists) return 0;
        Notify::to($userId, $title, $message, $bookingId);
        return 1;
    }
}