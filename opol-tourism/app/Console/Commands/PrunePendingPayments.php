<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\TouristBookingApiController;
use App\Models\PendingPayment;
use App\Services\PayMongoService;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Keeps pending_payments tidy. Runs hourly (see routes/console.php).
 *
 *  1. pending rows past their expiry: asks PayMongo first. If it was actually
 *     paid, the booking is created (money is never left unmatched). If not,
 *     the checkout session is closed at PayMongo and the row marked expired.
 *  2. finished rows (confirmed / expired / cancelled) older than 7 days are deleted.
 *  needs_review rows are NEVER deleted: they are paid payments an admin must handle.
 */
class PrunePendingPayments extends Command
{
    protected $signature = 'payments:prune-pending {--keep-days=7}';
    protected $description = 'Expire unpaid pending payments and delete old finished ones.';

    public function handle(): int
    {
        $paymongo   = new PayMongoService();
        $controller = app(TouristBookingApiController::class);
        $confirmed = $expired = 0;

        PendingPayment::where('status', 'pending')
            ->where('expires_at', '<', now())
            ->orderBy('created_at')->limit(200)->get()
            ->each(function (PendingPayment $row) use ($paymongo, $controller, &$confirmed, &$expired) {
                // Never got a link: nothing can have been paid.
                if (!$row->paymongo_link_id) {
                    $row->update(['status' => 'expired', 'resolved_at' => now()]);
                    $expired++;
                    return;
                }
                try {
                    $status = $paymongo->getLinkDetails($row->paymongo_link_id)['status'];
                    if ($status === 'paid') {
                        $controller->confirmPackageDraft(Request::create('/', 'POST', ['link_id' => $row->paymongo_link_id]));
                        $confirmed++;
                        return;
                    }
                    if ($status !== 'expired') {
                        $paymongo->expireCheckoutSession($row->paymongo_link_id);
                    }
                    $row->refresh();
                    if ($row->status === 'pending') {
                        $row->update(['status' => 'expired', 'resolved_at' => now()]);
                    }
                    $expired++;
                } catch (\Throwable $e) {
                    Log::warning('payments:prune-pending could not process a row, will retry', ['id' => $row->id, 'error' => $e->getMessage()]);
                }
            });

        $deleted = PendingPayment::whereIn('status', ['confirmed', 'expired', 'cancelled'])
            ->where('resolved_at', '<', now()->subDays((int) $this->option('keep-days')))
            ->delete();

        $this->info("confirmed late: {$confirmed}, expired: {$expired}, deleted old: {$deleted}");
        return self::SUCCESS;
    }
}