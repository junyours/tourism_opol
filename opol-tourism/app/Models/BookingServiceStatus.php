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