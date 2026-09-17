<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Str;

class TourGuideBooking extends Model
{
    protected $table     = 'tour_guide_bookings';
    protected $keyType   = 'string';
    public $incrementing = false;

    protected $fillable = [
        'id',
        'tourist_id',
        'tour_guide_id',

        // New
        'booking_type',   // package | custom | service_only
        'package_id',     // nullable → packages.id
        'service_id',     // nullable → services.id (service_only)
        'spot_ids',       // nullable JSON (custom: 1–3 spots)
        'end_date',       // nullable (multi-day packages)

        'booking_date',
        'start_time',
        'end_time',
        'meeting_point',
        'group_size',
        'notes',
        'services',       // JSON array of service IDs (custom booking)
        'guide_rate',
        'total_price',
        'status',
        'rejection_reason',
        'is_archived',
        'archived_at',

        // Payment (PayMongo) — previously missing here, so every write
        // to these columns in TouristBookingApiController was silently
        // dropped by mass-assignment protection: status flipped to
        // 'paid' correctly, but the payment details themselves never
        // saved.
        'paymongo_link_id',
        'paymongo_reference',
        'payment_reference',
        'paid_at',

        // Combined service_only booking support (transport + accommodation
        // together) — see their own migrations for full context.
        'transport_date',
        'ride_group_size',
    ];

    protected $casts = [
        'booking_date' => 'date',
        'end_date'     => 'date',
        'guide_rate'   => 'decimal:2',
        'total_price'  => 'decimal:2',
        'services'     => 'array',
        'spot_ids'     => 'array',
        'is_archived'  => 'boolean',
        'archived_at'  => 'datetime',
        'paid_at'      => 'datetime',
    ];

    // ── Payment fee accessors (calculated, not stored) ───────────────
    // total_price is always the net package price the guide/business
    // should receive. These derive the QR Ph gross-up on the fly so
    // the customer-facing checkout/receipt can show the fee breakdown
    // without needing extra DB columns.

    protected function feeAmount(): Attribute
    {
        return Attribute::make(
            get: function () {
                $rate = (float) config('services.paymongo.qrph_fee_rate', 0.015);
                return round(((float) $this->total_price) / (1 - $rate) - (float) $this->total_price, 2);
            },
        );
    }

    protected function chargedAmount(): Attribute
    {
        return Attribute::make(
            get: function () {
                $rate = (float) config('services.paymongo.qrph_fee_rate', 0.015);
                return round(((float) $this->total_price) / (1 - $rate), 2);
            },
        );
    }

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = Str::uuid();
            }
        });
    }

    // ── Relationships ─────────────────────────────────────────

    public function tourist()
    {
        return $this->belongsTo(User::class, 'tourist_id');
    }

    public function tourGuide()
    {
        return $this->belongsTo(User::class, 'tour_guide_id');
    }

    public function rating()
    {
        return $this->hasOne(TourGuideRating::class, 'booking_id');
    }

    // Separate from rating() above (hasOne, single guide rating) — a
    // service_only booking can have multiple services, each rated
    // independently. See ServiceRating's own doc comments.
    public function serviceRatings()
    {
        return $this->hasMany(ServiceRating::class, 'booking_id');
    }

    // Each service within a combined service_only booking has its own
    // independent approve/reject status — see BookingServiceStatus's
    // own doc comments for why this exists separately from this
    // booking's own single status column.
    public function serviceStatuses()
    {
        return $this->hasMany(BookingServiceStatus::class, 'booking_id');
    }

    // Package booking
    public function package()
    {
        return $this->belongsTo(Package::class, 'package_id');
    }

    // Service-only booking
    public function service()
    {
        return $this->belongsTo(Service::class, 'service_id');
    }

    // Custom booking — get spots from spot_ids JSON array
    public function spots()
    {
        return TouristAttraction::whereIn('id', $this->spot_ids ?? [])->get();
    }

    // ── Scopes ────────────────────────────────────────────────

    public function scopePackage($query)
    {
        return $query->where('booking_type', 'package');
    }

    public function scopeCustom($query)
    {
        return $query->where('booking_type', 'custom');
    }

    public function scopeServiceOnly($query)
    {
        return $query->where('booking_type', 'service_only');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopeArchived($query)
    {
        return $query->where('is_archived', true);
    }

    public function scopeNotArchived($query)
    {
        return $query->where('is_archived', false);
    }

    // ── Helpers ───────────────────────────────────────────────

    public function isPackage(): bool
    {
        return $this->booking_type === 'package';
    }

    public function isCustom(): bool
    {
        return $this->booking_type === 'custom';
    }

    public function isServiceOnly(): bool
    {
        return $this->booking_type === 'service_only';
    }
}