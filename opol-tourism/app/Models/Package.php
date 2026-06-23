<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Package extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id', 'name', 'description', 'price',
        'image_url', 'images', 'spot_ids', 'inclusions',
        'duration_days', 'max_pax', 'is_archived', 'created_by',
    ];

    protected $casts = [
        'images'        => 'array',
        'spot_ids'      => 'array',
        'price'         => 'decimal:2',
        'duration_days' => 'integer',
        'max_pax'       => 'integer',
        'is_archived'   => 'boolean',
        'created_at'    => 'datetime',
        'updated_at'    => 'datetime',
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

    // ── Relationships ─────────────────────────────────────────

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // Get the actual TouristAttraction models from spot_ids JSON array
    public function spots()
    {
        return TouristAttraction::whereIn('id', $this->spot_ids ?? [])->get();
    }

    public function bookings()
    {
        return $this->hasMany(TourGuideBooking::class, 'package_id');
    }

    // ── Scopes ────────────────────────────────────────────────

    public function scopeActive($query)
    {
        return $query->where('is_archived', false);
    }
}