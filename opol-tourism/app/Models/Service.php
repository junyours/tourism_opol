<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Service extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id', 'name', 'slug', 'description', 'category_id',
        'price', 'base_fare', 'price_per_km', 'max_passengers', 'unit', 'provider_name', 'provider_id',
        // Only ever meaningful for transportation-category services —
        // same optionality as base_fare/price_per_km above. Required at
        // submission time via the controller's validation
        // (required_if:category_id,24), not at the schema level.
        'vehicle_type', 'license_image', 'license_expiry',
        'vehicle_registration_image', 'vehicle_registration_expiry', 'rejection_reason',
        'barangay_id', 'address', 'image_url', 'images',
        'contact_person', 'contact_phone', 'contact_email',
        'operating_hours', 'status', 'is_active', 'is_archived',
        'created_by', 'approved_by', 'approved_at',
        'latitude', 'longitude',
    ];

    protected $casts = [
        'barangay_id'     => 'integer',
        'images'          => 'array',
        'operating_hours' => 'array',
        'is_active'       => 'boolean',
        'is_archived'     => 'boolean',
        'approved_at'     => 'datetime',
        'created_at'      => 'datetime',
        'updated_at'      => 'datetime',
        'deleted_at'      => 'datetime',
        'price'           => 'decimal:2',
        'base_fare'       => 'decimal:2',
        'price_per_km'    => 'decimal:2',
        'max_passengers'  => 'integer',
        'latitude'        => 'decimal:7',
        'longitude'       => 'decimal:7',
        'license_expiry'              => 'date',
        'vehicle_registration_expiry' => 'date',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = Str::uuid();
            }
            if (empty($model->slug)) {
                $model->slug = Str::slug($model->name);
            }
        });
    }

    // ── Relationships ─────────────────────────────────────────
    public function barangay()
    {
        return $this->belongsTo(Barangay::class, 'barangay_id');
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    // The real account link — a User with role 'local_provider'. Nullable:
    // older services may not have this set yet (see the migration
    // adding this column for why no automatic backfill was attempted).
    // provider_name is kept as-is for backward compatibility and as a
    // display fallback when provider_id isn't set; anything that needs
    // a REAL account (availability, admin reassignment, notifying the
    // provider) should go through this relationship instead.
    public function provider()
    {
        return $this->belongsTo(User::class, 'provider_id');
    }

    // ── Scopes ────────────────────────────────────────────────
    public function scopeActive($query)
    {
        return $query->where('is_active', true)->where('is_archived', false);
    }

    public function scopeByBarangay($query, $barangayId)
    {
        return $query->where('barangay_id', $barangayId);
    }

    // ── Accessors ─────────────────────────────────────────────
    public function getBarangayNameAttribute(): string
    {
        return $this->barangay?->name ?? '';
    }

    // Prefers the real linked account's name when available (always
    // current, since it reads live from the User record), falling back
    // to the legacy free-text provider_name for services that haven't
    // been linked to a real account yet.
    public function getProviderDisplayNameAttribute(): string
    {
        return $this->provider?->full_name ?? $this->provider_name ?? '';
    }

    // Same stable category_id already relied on by the mobile app's own
    // isTransport() check (see AddServiceScreen.tsx) — kept here as the
    // single source of truth for the backend side of that same check,
    // rather than hardcoding '24' inline wherever it's needed.
    public const TRANSPORTATION_CATEGORY_ID = 24;

    public function isTransportService(): bool
    {
        return (int) $this->category_id === self::TRANSPORTATION_CATEGORY_ID;
    }

    // Computes the total fare for a transportation service given a
    // route distance in kilometers — base_fare + (price_per_km ×
    // distance). Returns null (not 0) if either pricing field isn't
    // set, since a missing rate is a genuinely different situation
    // than a real, calculated free trip — callers should treat null as
    // "this service isn't priced for distance-based booking yet"
    // rather than displaying a misleading ₱0.
    public function computeTransportFare(float $distanceKm): ?float
    {
        if ($this->base_fare === null || $this->price_per_km === null) {
            return null;
        }
        return round((float) $this->base_fare + ((float) $this->price_per_km * $distanceKm), 2);
    }
}