<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\TouristBookingApiController;
use App\Models\Package;
use App\Models\PendingPayment;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Manually finishes a package payment (for example one made BEFORE pending_payments existed).
 *
 *   php artisan payments:recover-package cs_xxxxxxxx
 *
 * If no saved pending payment exists for that session, pass the details:
 *   --tourist=ID --guide=ID --package=ID --date=2026-10-20 --size=2 [--meeting=...]
 *
 * PayMongo is asked first: an unpaid session never becomes a booking.
 */
class RecoverPackagePayment extends Command
{
    protected $signature = 'payments:recover-package
        {link_id : PayMongo checkout session id (cs_...)}
        {--tourist=} {--guide=} {--package=} {--date=} {--size=} {--meeting=}';

    protected $description = 'Create the missing booking for a paid PayMongo package checkout session.';

    public function handle(): int
    {
        $linkId = $this->argument('link_id');

        if (!PendingPayment::where('paymongo_link_id', $linkId)->exists()) {
            foreach (['tourist', 'guide', 'package', 'date', 'size'] as $o) {
                if (!$this->option($o)) {
                    $this->error("No saved payment for this session. Re-run with --tourist --guide --package --date --size (missing --{$o}).");
                    return self::FAILURE;
                }
            }
            $package = Package::findOrFail($this->option('package'));
            $size    = (int) $this->option('size');
            PendingPayment::create([
                'id' => (string) Str::uuid(), 'tourist_id' => $this->option('tourist'), 'kind' => 'package',
                'paymongo_link_id' => $linkId, 'amount' => $package->price * $size, 'status' => 'pending',
                'payload' => [
                    'tourist_id' => $this->option('tourist'), 'package_id' => $package->id,
                    'tour_guide_id' => $this->option('guide'), 'booking_date' => $this->option('date'),
                    'group_size' => $size, 'meeting_point' => $this->option('meeting'), 'notes' => null,
                    'total_price' => $package->price * $size, 'booking_type' => 'package',
                ],
            ]);
        }

        $res  = app(TouristBookingApiController::class)->confirmPackageDraft(Request::create('/', 'POST', ['link_id' => $linkId]));
        $body = json_decode($res->getContent(), true) ?: [];

        if ($res->getStatusCode() === 200) {
            $this->info('Booking created or already existed: ' . ($body['data']['id'] ?? ''));
            return self::SUCCESS;
        }
        $this->error(($body['message'] ?? 'Failed') . ' (HTTP ' . $res->getStatusCode() . ')');
        return self::FAILURE;
    }
}