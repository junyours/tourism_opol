<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A payment attempt, saved BEFORE the PayMongo link exists so a payment can
 * always be matched to what was booked. See the pending_payments migration
 * for the status values.
 */
class PendingPayment extends Model
{
    public $incrementing = false;
    protected $keyType   = 'string';

    protected $fillable = [
        'id', 'tourist_id', 'kind', 'paymongo_link_id', 'payload', 'amount',
        'status', 'failure_reason', 'resolution_note', 'booking_id', 'expires_at', 'resolved_at',
    ];

    protected $casts = [
        'payload'     => 'array',
        'amount'      => 'decimal:2',
        'expires_at'  => 'datetime',
        'resolved_at' => 'datetime',
    ];
}