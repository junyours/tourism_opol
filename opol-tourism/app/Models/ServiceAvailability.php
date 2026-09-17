<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ServiceAvailability extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id', 'service_id', 'date', 'period', 'status',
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

    public function service()
    {
        return $this->belongsTo(Service::class, 'service_id');
    }

    // ── Scopes ────────────────────────────────────────────────

    public function scopeBlocked($query)
    {
        return $query->where('status', 'blocked');
    }

    public function scopeForDate($query, $date)
    {
        return $query->where('date', $date);
    }

    // ── Helpers ───────────────────────────────────────────────
    // Same semantics as Availability::isAvailable()/block()/unblock() —
    // deliberately mirrored so ServiceOnlyBookingController's existing
    // logic barely changes, just swaps which model/key it calls.

    public static function isAvailable(string $serviceId, string $date, ?string $period = null): bool
    {
        $query = static::where('service_id', $serviceId)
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

    public static function block(string $serviceId, string $date, ?string $period = null): void
    {
        static::updateOrCreate(
            ['service_id' => $serviceId, 'date' => $date, 'period' => $period],
            ['status' => 'blocked']
        );
    }

    public static function unblock(string $serviceId, string $date, ?string $period = null): void
    {
        static::where('service_id', $serviceId)
              ->where('date', $date)
              ->where('period', $period)
              ->delete();
    }
}