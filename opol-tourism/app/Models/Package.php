<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Carbon\Carbon;
use App\Support\AttractionRules;

class Package extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id', 'name', 'description', 'price',
        'image_url', 'images', 'spot_ids', 'inclusions',
        'duration_days', 'max_pax', 'is_archived', 'created_by',
        // Manual, admin-controlled toggle — independent of any attraction's
        // own status. A package can be turned off entirely regardless of
        // whether its attractions are fine, same as an attraction can be
        // turned off regardless of any package containing it.
        'is_active',
    ];

    protected $casts = [
        'images'        => 'array',
        'spot_ids'      => 'array',
        'price'         => 'decimal:2',
        'duration_days' => 'integer',
        'max_pax'       => 'integer',
        'is_archived'   => 'boolean',
        'is_active'     => 'boolean',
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

    // ── Availability ──────────────────────────────────────────
    //
    // Two genuinely different reasons a package can be unavailable, and
    // this deliberately keeps them separate rather than collapsing both
    // into one boolean, since the actual cause matters for what the
    // admin/tourist should be told:
    //   1. The package's OWN is_active toggle is off — a manual, blanket
    //      decision by the admin, independent of any single date.
    //   2. One of its included spots is unavailable — either entirely
    //      (that spot's own is_active is off, with its own
    //      inactive_reason) or specifically on the date being checked
    //      (a specific_date or recurring_weekday block on that spot).
    // Both isAvailable() (blanket, no date) and isAvailableOnDate()
    // (date-specific) return the same shape: ['available' => bool,
    // 'reason' => string|null] — never just a bare boolean, since
    // "not available" alone tells a tourist nothing about why, and an
    // admin needs the same context to know whether to act on the
    // package itself or the attraction underneath it.

    // Blanket check — ignores any date-specific attraction blocks
    // entirely, since those only matter once an actual booking date is
    // known. Used wherever a package is shown without a date in
    // context yet (e.g. a package listing/browse screen).
    public function isAvailable(): array
    {
        if (!$this->is_active) {
            return ['available' => false, 'reason' => 'This package is currently unavailable.'];
        }

        if ($this->is_archived) {
            return ['available' => false, 'reason' => 'This package is no longer offered.'];
        }

        // A package with no attractions can never be visited.
        if (empty($this->spot_ids)) {
            return ['available' => false, 'reason' => 'This package has no attractions yet.'];
        }

        // Same rule used everywhere else: every attraction must be approved,
        // active, not archived and not deleted. A deleted or archived
        // attraction used to slip through here because spots() skips ids
        // that no longer exist.
        $problems = AttractionRules::problemsFor($this->spot_ids);
        if ($problems) {
            return ['available' => false, 'reason' => AttractionRules::summary($problems)];
        }

        return ['available' => true, 'reason' => null];
    }

    // Date-specific check — same blanket checks as isAvailable() above,
    // PLUS whether any included spot has a specific_date or
    // recurring_weekday block covering this exact date. This is what a
    // tourist's own date picker needs to call for every visible date,
    // so a package correctly greys out on a date one of its attractions
    // is closed for, even while the attraction and package are both
    // otherwise fully active.
    public function isAvailableOnDate(Carbon $date): array
    {
        $blanket = $this->isAvailable();
        if (!$blanket['available']) {
            return $blanket;
        }

        foreach ($this->spots() as $spot) {
            $block = $spot->isBlockedOn($date);
            if ($block) {
                return [
                    'available' => false,
                    'reason'    => "{$spot->name} is closed on this date: {$block['reason']}",
                ];
            }
        }

        return ['available' => true, 'reason' => null];
    }
}