<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Review extends Model
{
    use SoftDeletes;

    protected $table = 'reviews';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'id',
        'user_id',
        'tourist_spot_id',
        'product_id',
        'service_id',
        'rating',
        'title',
        'comment',
        'images',
        'is_visible',
        'is_archived',
        'flagged',
        'flagged_reason',
        // Ties this review to the specific visit that earned it, letting
        // a tourist leave a separate review each time they complete a new
        // visit to the same spot, instead of only ever having one review
        // per spot overall.
        'visit_id',
        // Added for the "post anonymously" feature — without these two,
        // Review::create([...]) would silently discard both fields on
        // every write, the same class of bug found on TourGuideRating.
        'is_anonymous',
        'anonymous_name',
    ];

    protected $casts = [
        'images'       => 'array',
        'is_visible'   => 'boolean',
        'is_archived'  => 'boolean',
        'flagged'      => 'boolean',
        'rating'       => 'integer',
        'is_anonymous' => 'boolean',
    ];

    // ── Relationships ─────────────────────────────────────────

    public function user()
    {
        return $this->belongsTo(Profile::class, 'user_id');
    }

    public function spot()
    {
        return $this->belongsTo(TouristAttraction::class, 'tourist_spot_id');
    }
}