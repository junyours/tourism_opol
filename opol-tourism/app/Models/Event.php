<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Event extends Model
{
    use SoftDeletes;

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'name', 'type', 'slug', 'description', 'start_date', 'end_date',
        'location', 'venue', 'poster_url', 'images',
        'contact_person', 'contact_phone', 'contact_email',
        'notify_enabled', 'max_attendees', 'registration_required',
        'status', 'is_active', 'is_archived', 'created_by',
        'qr_code_url', 'qr_code_data',
    ];

    protected $casts = [
        'start_date'             => 'datetime',
        'end_date'                => 'datetime',
        'images'                  => 'array',
        'notify_enabled'          => 'boolean',
        'registration_required'   => 'boolean',
        'is_active'                => 'boolean',
        'is_archived'              => 'boolean',
    ];

    // ── Computed status ────────────────────────────────────────
    // Derived from start_date/end_date rather than relying on the
    // manually-set 'status' column staying in sync with the clock (no
    // cron job flips it). 'status' column itself is only meaningful for
    // an explicit admin override ('cancelled') — everything else is
    // computed live.
    public function getComputedStatusAttribute(): string
    {
        if ($this->status === 'cancelled') return 'cancelled';

        $now = now();
        if ($now->lt($this->start_date)) return 'upcoming';
        if ($now->lte($this->end_date))   return 'ongoing';
        return 'past';
    }

    // Tourist-facing grouping used by the "See All" list — collapses
    // upcoming + ongoing into one bucket ("not finished yet") vs a
    // separate "past" bucket, matching the two-group list the mobile
    // app shows.
    public function getIsPastAttribute(): bool
    {
        return $this->computed_status === 'past';
    }

    // "Event" or "Activity" — capitalized for display. Kept as a
    // separate accessor rather than inline ucfirst() everywhere it's
    // shown, so the label logic only lives in one place.
    public function getTypeLabelAttribute(): string
    {
        return ucfirst($this->type ?? 'event');
    }

    // ── Archive / restore — same shape as TouristAttraction ──────
    public function archive(): void
    {
        $this->update(['is_archived' => true, 'is_active' => false]);
    }

    public function restore(): void
    {
        $this->update(['is_archived' => false, 'is_active' => true]);
    }

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($event) {
            if (empty($event->id)) $event->id = (string) Str::uuid();
        });
    }

    public function checkIns()
    {
        return $this->hasMany(EventCheckIn::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}