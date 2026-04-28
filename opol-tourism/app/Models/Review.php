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
    ];

    protected $casts = [
        'images'      => 'array',
        'is_visible'  => 'boolean',
        'is_archived' => 'boolean',
        'flagged'     => 'boolean',
        'rating'      => 'integer',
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