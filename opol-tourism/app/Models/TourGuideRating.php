<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TourGuideRating extends Model
{
    const UPDATED_AT = null; // tour_guide_ratings has no updated_at column

    protected $fillable = [
        'id',
        'booking_id',
        'tourist_id',
        'rating',
        'review', // ← fixed: was 'comment', column is actually 'review'
    ];

    protected $keyType = 'string';
    public $incrementing = false;

    // Rating belongs to a booking (booking has tour_guide_id)
    public function booking()
    {
        return $this->belongsTo(TourGuideBooking::class, 'booking_id');
    }

    // Tourist who left the review
    public function tourist()
    {
        return $this->belongsTo(User::class, 'tourist_id');
    }
}