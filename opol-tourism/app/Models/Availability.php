<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Availability extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id', 'user_id', 'date', 'status',
    ];

    protected $casts = [
        'date'       => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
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

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    // ── Scopes ────────────────────────────────────────────────

    public function scopeAvailable($query)
    {
        return $query->where('status', 'available');
    }

    public function scopeBlocked($query)
    {
        return $query->where('status', 'blocked');
    }

    public function scopeForDate($query, $date)
    {
        return $query->where('date', $date);
    }

    // ── Helpers ───────────────────────────────────────────────

    public static function isAvailable(string $userId, string $date): bool
    {
        return !static::where('user_id', $userId)
                      ->where('date', $date)
                      ->where('status', 'blocked')
                      ->exists();
    }

    public static function block(string $userId, string $date): void
    {
        static::updateOrCreate(
            ['user_id' => $userId, 'date' => $date],
            ['status' => 'blocked']
        );
    }
}