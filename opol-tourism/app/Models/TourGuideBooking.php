<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TourGuideBooking extends Model
{
    protected $table     = 'tour_guide_bookings';
    protected $keyType   = 'string';
    public $incrementing = false;

    protected $fillable = [
        'id', 'tourist_id', 'tour_guide_id', 'package_id',
        'booking_date', 'start_time', 'end_time', 'meeting_point',
        'group_size', 'notes', 'status', 'total_price',
    ];

    protected $casts = [
        'booking_date' => 'date',
        'total_price'  => 'decimal:2',
    ];

    public function tourist()   { return $this->belongsTo(User::class, 'tourist_id'); }
    public function tourGuide() { return $this->belongsTo(User::class, 'tour_guide_id'); }
    public function package()   { return $this->belongsTo(TourPackage::class, 'package_id'); }
    public function rating()    { return $this->hasOne(TourGuideRating::class, 'booking_id'); }
}
