<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class TouristAttraction extends Model
{
    use HasFactory;

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'id', 'name', 'slug', 'description', 'category_id',
        'barangay_id', 'address', 'latitude', 'longitude',
        'image_url', 'images', 'status', 'is_active', 'is_archived',
        // The reason an admin gave when marking this spot inactive (e.g.
        // "Under maintenance") — shown to tourists and admins wherever
        // the spot's unavailability needs explaining, and to any package
        // that includes this spot. Cleared automatically on reactivation.
        'inactive_reason',
        // Array of specific-date / recurring-weekday blocks, each with
        // its own reason — see the migration for the exact entry shape.
        // A JSON column rather than a separate table, same convention as
        // images/operating_hours below.
        'blocked_dates',
        'entrance_fee', 'operating_hours', 'contact_person',
        'contact_phone', 'contact_email', 'qr_code_url', 'qr_code_data',
        'weather_lat', 'weather_lng', 'created_by', 'approved_by', 'approved_at',
    ];

    protected $casts = [
        'category_id'    => 'integer',
        'barangay_id'    => 'integer',
        'images'         => 'array',
        'blocked_dates'  => 'array',
        'operating_hours'=> 'array',
        'entrance_fee'   => 'decimal:2',
        'latitude'       => 'decimal:8',
        'longitude'      => 'decimal:8',
        'weather_lat'    => 'decimal:8',
        'weather_lng'    => 'decimal:8',
        'is_active'      => 'boolean',
        'is_archived'    => 'boolean',
        'approved_at'    => 'datetime',
        'created_at'     => 'datetime',
        'updated_at'     => 'datetime',
        'deleted_at'     => 'datetime',
        'total_visits'   => 'integer',
        'average_rating' => 'decimal:2',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($spot) {
            if (empty($spot->id)) {
                $spot->id = Str::uuid()->toString();
            }
            if (empty($spot->slug)) {
                $spot->slug = Str::slug($spot->name);
            }
        });

        static::updating(function ($spot) {
            if ($spot->isDirty('name') && empty($spot->slug)) {
                $spot->slug = Str::slug($spot->name);
            }
        });
    }

    // ── Relationships ─────────────────────────────────────────
    public function category()
    {
        return $this->belongsTo(Category::class, 'category_id', 'id');
    }

    public function barangay()
    {
        return $this->belongsTo(Barangay::class, 'barangay_id');
    }

    public function amenities()
    {
        return $this->belongsToMany(
            Amenity::class,
            'tourist_attraction_amenities',
            'tourist_attraction_id',
            'amenity_id'
        );
    }

    public function activities()
    {
        return $this->belongsToMany(
            Activity::class,
            'tourist_attraction_activities',
            'tourist_attraction_id',
            'activity_id'
        );
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    // Returns the specific block entry covering this date, if any — a
    // Carbon instance in, the matching entry (as a plain array, with its
    // own 'reason') out, or null if the date is genuinely open. Callers
    // need the actual entry, not just a boolean, since a blocked date
    // should always be explainable, not just greyed out with no
    // context — same reasoning as the whole-attraction is_active
    // toggle's own required reason.
    //
    // No query here (unlike a relationship-backed version) — blocked_dates
    // is a JSON column already loaded with the model itself, so this is
    // just an in-memory scan of a small array.
    public function isBlockedOn(\Carbon\Carbon $date): ?array
    {
        foreach ($this->blocked_dates ?? [] as $block) {
            if (($block['type'] ?? null) === 'specific_date') {
                if (($block['blocked_date'] ?? null) === $date->toDateString()) {
                    return $block;
                }
            } elseif (($block['type'] ?? null) === 'recurring_weekday') {
                if ((int) ($block['weekday'] ?? -1) === $date->dayOfWeek) {
                    return $block;
                }
            }
        }
        return null;
    }

    // ── Scopes ────────────────────────────────────────────────
    public function scopeActive($query)
    {
        return $query->where('is_active', true)
                     ->where('is_archived', false)
                     ->where('status', 'approved');
    }

    public function scopeArchived($query)
    {
        return $query->where('is_archived', true);
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeByCategory($query, $categoryId)
    {
        return $query->where('category_id', $categoryId);
    }

    public function scopeByBarangay($query, $barangayId)
    {
        return $query->where('barangay_id', $barangayId);
    }

    // ✅ FIX: Changed ILIKE → LIKE
    // ILIKE is PostgreSQL-only and silently fails on MySQL.
    // LIKE on MySQL with utf8mb4_unicode_ci is already case-insensitive.
    public function scopeSearch($query, $term)
    {
        return $query->where(function ($q) use ($term) {
            $q->where('name', 'LIKE', "%{$term}%")
              ->orWhere('description', 'LIKE', "%{$term}%")
              ->orWhere('address', 'LIKE', "%{$term}%");
        });
    }

    // ── Actions ───────────────────────────────────────────────
    public function archive()
    {
        $this->is_archived = true;
        $this->deleted_at  = now();
        $this->save();
    }

    public function restore()
    {
        $this->is_archived = false;
        $this->deleted_at  = null;
        $this->save();
    }

    public function approve($userId)
    {
        $this->status      = 'approved';
        $this->approved_by = $userId;
        $this->approved_at = now();
        $this->save();
    }

    public function reject()
    {
        $this->status = 'rejected';
        $this->save();
    }

    // ── Accessors ─────────────────────────────────────────────
    public function getFullAddressAttribute()
    {
        $barangayName = $this->barangay?->name ?? '';
        return $this->address . ', Barangay ' . $barangayName . ', Opol, Misamis Oriental';
    }

    public function getGoogleMapsLinkAttribute()
    {
        if ($this->latitude && $this->longitude) {
            return "https://www.google.com/maps?q={$this->latitude},{$this->longitude}";
        }
        return null;
    }

    public function getBarangayNameAttribute()
    {
        return $this->barangay?->name ?? '';
    }
}