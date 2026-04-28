<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TourGuideBooking extends Model
{
    protected $table     = 'tour_guide_bookings';
    protected $keyType   = 'string';
    public $incrementing = false;

    protected $fillable = [
        'id',
        'tourist_id',
        'tour_guide_id',
        'spot_id',
        'booking_date',
        'start_time',
        'end_time',
        'meeting_point',
        'group_size',
        'notes',
        'services',
        'guide_rate',
        'total_price',
        'status',
        'rejection_reason',
    ];

    protected $casts = [
        'booking_date' => 'date',
        'guide_rate'   => 'decimal:2',
        'total_price'  => 'decimal:2',
        'services'     => 'array',   // auto encode/decode JSON
    ];

    public function tourist()   { return $this->belongsTo(User::class, 'tourist_id'); }
    public function tourGuide() { return $this->belongsTo(User::class, 'tour_guide_id'); }
    public function spot()      { return $this->belongsTo(TouristAttraction::class, 'spot_id'); }
    public function rating()    { return $this->hasOne(TourGuideRating::class, 'booking_id'); }
}