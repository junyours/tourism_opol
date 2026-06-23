<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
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
    ];

    protected $casts = [
        'booking_date' => 'date',
        'end_date'     => 'date',
        'guide_rate'   => 'decimal:2',
        'total_price'  => 'decimal:2',
        'services'     => 'array',
        'spot_ids'     => 'array',
    ];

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