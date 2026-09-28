<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class BookingServiceStatus extends Model
{
    protected $table     = 'booking_service_statuses';
    protected $keyType   = 'string';
    public $incrementing = false;

    protected $fillable = [
        'id',
        'booking_id',
        'service_id',
        'status',
        'rejection_reason',
        // Per-service scheduling details for a Custom Tour's add-on
        // services — each service has its own date/time/route,
        // separate from the booking's own single booking_date. Without
        // these in $fillable, create() silently drops them (or throws a
        // mass-assignment error under strict mode), so nothing ever
        // gets saved and blockServicesForBooking() would have no dates
        // to block on payment.
        'service_date',
        'service_time',
        'service_check_in',
        'service_check_out',
        'service_distance_km',
        'service_meeting_point',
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

    public function booking()
    {
        return $this->belongsTo(TourGuideBooking::class, 'booking_id');
    }

    public function service()
    {
        return $this->belongsTo(Service::class, 'service_id');
    }
}