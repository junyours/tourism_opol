<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TourPackage extends Model
{
    protected $table    = 'tour_packages';
    protected $keyType  = 'string';
    public $incrementing = false;

    protected $fillable = [
        'id', 'tour_guide_id', 'created_by', 'name', 'description',
        'spots_included', 'duration_hours', 'price', 'max_group_size',
        'meeting_point', 'is_active', 'is_archived',
    ];

    protected $casts = [
        'spots_included' => 'array',
        'is_active'      => 'boolean',
        'is_archived'    => 'boolean',
        'price'          => 'decimal:2',
    ];

    public function tourGuide()
    {
        return $this->belongsTo(User::class, 'tour_guide_id');
    }

    public function bookings()
    {
        return $this->hasMany(TourGuideBooking::class, 'package_id');
    }

    public function completedBookings()
    {
        return $this->bookings()->where('status', 'completed');
    }
}
