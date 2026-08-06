<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TourGuideRating extends Model
{
    const UPDATED_AT = null; // tour_guide_ratings has no updated_at column

    // Verified directly against the actual database schema (SQL dump):
    // id, booking_id, tourist_id, tour_guide_id, rating, comment, created_at.
    // A previous version of this file had a comment claiming the column
    // was 'review' instead of 'comment' — that was never actually true;
    // it broke every write/read of the comment text until corrected here.
    // tour_guide_id was also wrongly left out of $fillable before — it IS
    // a real column, so leaving it out silently discarded it on every
    // TourGuideRating::create([...]) call.
    protected $fillable = [
        'id',
        'booking_id',
        'tourist_id',
        'tour_guide_id',
        'rating',
        'comment',
        // Added for the "post anonymously" feature — without these two,
        // TourGuideRating::create([...]) would silently discard both
        // fields on every write, exactly like the earlier guide_rate bug.
        'is_anonymous',
        'anonymous_name',
    ];

    protected $casts = [
        'is_anonymous' => 'boolean',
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