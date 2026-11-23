<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class PayMongoService
{
    private string $secretKey;
    private string $webhookSecret;
    private string $baseUrl = 'https://api.paymongo.com/v1';

    public function __construct()
    {
        $this->secretKey     = config('services.paymongo.secret_key');
        $this->webhookSecret = config('services.paymongo.webhook_secret');
    }

    public function createPaymentLink(
        string $bookingId,
        float  $amount,
        string $description,
    ): array {
        
        $feeRate       = (float) config('services.paymongo.qrph_fee_rate', 0.015);
        $netAmount     = round($amount, 2);
        $chargedAmount = round($netAmount / (1 - $feeRate), 2);
        $feeAmount     = round($chargedAmount - $netAmount, 2);

        $amountInCentavos = (int) round($chargedAmount * 100);

        $response = Http::withBasicAuth($this->secretKey, '')
            ->post("{$this->baseUrl}/checkout_sessions", [
                'data' => [
                    'attributes' => [
                        'send_email_receipt' => false,
                        // The hosted page already shows the line item name as the
                        // title, so the separate description row repeated the same
                        // text. Hide the description row and the line-item list.
                        // The line item below is still required by PayMongo (it
                        // carries the amount). The Subtotal / Fees / Total Due
                        // block is part of PayMongo's page and can't be hidden.
                        'show_description'   => false,
                        'show_line_items'    => false,
                        'description'        => $description,
                        'line_items' => [[
                            'name'     => $description,
                            'amount'   => $amountInCentavos,
                            'currency' => 'PHP',
                            'quantity' => 1,
                        ]],
                        'payment_method_types' => ['qrph', 'gcash', 'card', 'paymaya'],
                        'reference_number'      => $bookingId,
                        'success_url' => config('app.url') . "/payment/success?draft={$bookingId}",
                        'cancel_url'  => config('app.url') . "/payment/cancel?draft={$bookingId}",
                    ],
                ],
            ]);

        if (!$response->successful()) {
            throw new \Exception('PayMongo error: ' . $response->body());
        }

        $data = $response->json();

        return [
            'link_id'        => $data['data']['id'],
            'checkout_url'   => $data['data']['attributes']['checkout_url'],
            'reference'      => $data['data']['attributes']['reference_number'],
            'status'         => $data['data']['attributes']['payment_intent']['attributes']['status'] ?? 'awaiting_payment_method',
            'net_amount'     => $netAmount,
            'charged_amount' => $chargedAmount,
            'fee_amount'     => $feeAmount,
        ];
    }

    /**
     * Closes a checkout session at PayMongo so an old, unpaid link can never be
     * paid later. Best effort: a failure just means the link lives a little longer.
     */
    public function expireCheckoutSession(string $sessionId): bool
    {
        $response = Http::withBasicAuth($this->secretKey, '')
            ->post("{$this->baseUrl}/checkout_sessions/{$sessionId}/expire");

        return $response->successful();
    }

    /**
     * Get the payment status for a checkout session.
     *
     * Checks the session-level status FIRST — PayMongo sets this to "expired"
     * when the session times out, and the payment intent status alone won't
     * reflect that. Only falls through to payment intent status if the session
     * itself is still active.
     */
    public function getLinkStatus(string $sessionId): string
    {
        return $this->getLinkDetails($sessionId)['status'];
    }

    /**
     * Same lookup as getLinkStatus(), but also returns which payment method was
     * actually used (GCash, card, PayMaya, or QR Ph) — for the tourist's Payment
     * History receipt, which shows this alongside the amount and date.
     *
     * BEST EFFORT: PayMongo's checkout_sessions response includes a `payments`
     * array once paid, each entry carrying `attributes.source.type`. This is
     * based on PayMongo's documented checkout session shape, not verified
     * against this project's own live response — if a real paid session ever
     * comes back with 'method' => null despite paying successfully, check
     * `attributes.payments` in the raw response and adjust the path below.
     */
    public function getLinkDetails(string $sessionId): array
    {
        $response = Http::withBasicAuth($this->secretKey, '')
            ->get("{$this->baseUrl}/checkout_sessions/{$sessionId}");

        if (!$response->successful()) {
            throw new \Exception('PayMongo error: ' . $response->body());
        }

        $attrs = $response->json()['data']['attributes'];

        // ── Session-level status (catches 'expired') ──────────────
        $sessionStatus = $attrs['status'] ?? null;
        if ($sessionStatus === 'expired') {
            return ['status' => 'expired', 'method' => null];
        }

        // ── Payment intent status (catches 'succeeded' / paid) ────
        $piStatus = $attrs['payment_intent']['attributes']['status'] ?? null;
        $status   = $piStatus === 'succeeded' ? 'paid' : ($piStatus ?? 'pending');

        // ── Which method actually paid (best effort — see docblock) ──
        $method = $attrs['payments'][0]['attributes']['source']['type']
            ?? $attrs['payment_intent']['attributes']['payments'][0]['attributes']['source']['type']
            ?? null;

        return ['status' => $status, 'method' => $method];
    }

    /**
     * Verify the `Paymongo-Signature` header against the raw request body.
     * Header format: t=<timestamp>,te=<test_signature>,li=<live_signature>
     */
    public function verifyWebhookSignature(string $rawPayload, ?string $signatureHeader): bool
    {
        if (!$signatureHeader || !$this->webhookSecret) {
            return false;
        }

        $parts = [];
        foreach (explode(',', $signatureHeader) as $pair) {
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, null);
            $parts[$key] = $value;
        }

        $timestamp = $parts['t'] ?? null;
        // Use 'li=' live signature in production, 'te=' test signature in sandbox.
        $isLive    = str_starts_with($this->secretKey, 'sk_live');
        $signature = $isLive ? ($parts['li'] ?? null) : ($parts['te'] ?? null);

        if (!$timestamp || !$signature) {
            return false;
        }

        $signedPayload = "{$timestamp}.{$rawPayload}";
        $expected      = hash_hmac('sha256', $signedPayload, $this->webhookSecret);

        return hash_equals($expected, $signature);
    }

    /**
     * Extract the checkout session id (used as our `link_id`) from a webhook event.
     */
    public function extractCheckoutSessionId(array $event): ?string
    {
        $resource = $event['data']['attributes']['data'] ?? null;
        if (!$resource) return null;

        // FIX: for 'checkout_session.payment.paid' events (confirmed via
        // an actual production webhook payload), the inner resource IS
        // the checkout session itself (type: "checkout_session") — its
        // own top-level 'id' is directly the session id we want. This
        // was previously missed entirely; the code only checked for a
        // payment/payment_intent resource that REFERENCES a parent
        // session via checkout_session_id or a relationship, which
        // doesn't apply here since this resource already IS the session.
        if (($resource['type'] ?? null) === 'checkout_session' && !empty($resource['id'])) {
            return $resource['id'];
        }

        // Fallback for other event types (e.g. payment_intent.succeeded,
        // payment.paid) where the resource is a payment/payment_intent
        // that references its parent checkout session instead of being
        // one itself.
        return $resource['attributes']['checkout_session_id']
            ?? $resource['relationships']['checkout_session']['data']['id']
            ?? null;
    }
}