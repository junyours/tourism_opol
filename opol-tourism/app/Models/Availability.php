<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Availability extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id', 'user_id', 'date', 'period', 'status',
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

    // $period is optional and fully backward compatible — every
    // existing caller that doesn't pass it gets the exact same
    // behavior as before (any blocked row for that date blocks it,
    // full stop).
    //
    // When $period IS passed (transportation-specific: 'morning' or
    // 'afternoon'), a block for the OTHER half of the day no longer
    // counts — a provider blocked all morning can still be booked in
    // the afternoon. A row with period NULL or 'full_day' still blocks
    // both halves, since that's the pre-existing meaning of a plain
    // whole-day block and shouldn't quietly stop working for services
    // that don't care about the distinction.
    public static function isAvailable(string $userId, string $date, ?string $period = null): bool
    {
        $query = static::where('user_id', $userId)
                      ->where('date', $date)
                      ->where('status', 'blocked');

        if ($period !== null) {
            $query->where(function ($q) use ($period) {
                $q->whereNull('period')
                  ->orWhere('period', 'full_day')
                  ->orWhere('period', $period);
            });
        }

        return !$query->exists();
    }

    // $period defaults to null, matching the pre-existing whole-day
    // block behavior exactly when omitted. Passing 'morning' or
    // 'afternoon' creates/updates a period-specific block instead —
    // a genuinely separate row from a whole-day block on the same
    // date, since they mean different things.
    public static function block(string $userId, string $date, ?string $period = null): void
    {
        static::updateOrCreate(
            ['user_id' => $userId, 'date' => $date, 'period' => $period],
            ['status' => 'blocked']
        );
    }

    // Companion to block() — didn't exist before (blocking previously
    // had no corresponding way to reverse it through the model at
    // all), needed now so the provider-side availability UI can
    // actually un-block a period once set.
    public static function unblock(string $userId, string $date, ?string $period = null): void
    {
        static::where('user_id', $userId)
              ->where('date', $date)
              ->where('period', $period)
              ->delete();
    }
}