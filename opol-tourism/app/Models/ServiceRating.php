<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ServiceRating extends Model
{
    protected $table     = 'service_ratings';
    protected $keyType   = 'string';
    public $incrementing = false;

    protected $fillable = [
        'id',
        'booking_id',
        'service_id',
        'tourist_id',
        'rating',
        'comment',
        'is_anonymous',
        'anonymous_name',
    ];

    protected $casts = [
        'rating'       => 'integer',
        'is_anonymous' => 'boolean',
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

    public function tourist()
    {
        return $this->belongsTo(User::class, 'tourist_id');
    }
}