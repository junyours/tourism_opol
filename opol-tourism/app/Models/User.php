<?php

namespace App\Models;

use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $table = 'profiles';

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id', 'email', 'full_name', 'phone', 'barangay_id', 'address',
        'bio', 'avatar_url', 'password', 'remember_token', 'role',
        'is_active', 'is_archived', 'email_verified', 'last_login', 'sex', 'origin', 'country',
        'must_change_password', 'approval_status', 'rejection_reason',
        // FIX: guide_rate was missing from $fillable entirely — every
        // User::create([...'guide_rate'=>...]) / $user->update(['guide_rate'=>...])
        // call in UserController was silently discarding this field due to
        // Laravel's mass-assignment protection, even though the admin form
        // submitted it correctly. Reads (e.g. $guide->guide_rate in
        // TourGuideController::guideDetailJson()) were unaffected since
        // $fillable only governs mass-assignment writes, not attribute reads.
        'guide_rate',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'last_login'           => 'datetime',
        'is_active'            => 'boolean',
        'is_archived'          => 'boolean',
        'email_verified'       => 'boolean',
        'must_change_password' => 'boolean',
        'created_at'           => 'datetime',
        'updated_at'           => 'datetime',
        'deleted_at'           => 'datetime',
        'guide_rate'           => 'decimal:2',
    ];

    // ── Role helpers ──────────────────────────────────────────
    public function hasRole(string $role): bool
    {
        return $this->role === $role;
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isBarangayStaff(): bool
    {
        return $this->role === 'barangay_staff';
    }

    public function isTourist(): bool
    {
        return $this->role === 'tourist';
    }

    public function isTourGuide(): bool
    {
        return $this->role === 'tour_guide';
    }

    public function isSystemUser(): bool
    {
        return in_array($this->role, ['admin', 'barangay_staff']);
    }

    // ── Relationships ─────────────────────────────────────────
    public function barangay()
    {
        return $this->belongsTo(Barangay::class, 'barangay_id');
    }

    public function providerDocuments()
    {
        return $this->hasMany(ProviderDocument::class, 'provider_id');
    }

    public function visitHistory()
    {
        return $this->hasMany(VisitHistory::class, 'tourist_id');
    }

    public function reviews()
    {
        return $this->hasMany(Review::class, 'user_id');
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class, 'user_id');
    }

    // ── Scopes ────────────────────────────────────────────────
    public function scopeActive($query)
    {
        return $query->where('is_active', true)->where('is_archived', false);
    }

    public function scopeByRole($query, $role)
    {
        return $query->where('role', $role);
    }

    public function scopeByBarangay($query, $barangayId)
    {
        return $query->where('barangay_id', $barangayId);
    }

    // ── Name accessor (alias for full_name) ───────────────────
    public function getNameAttribute(): string
    {
        return $this->full_name ?? '';
    }

    public function setNameAttribute(string $value): void
    {
        $this->attributes['full_name'] = $value;
    }

    // ── Barangay name accessor ────────────────────────────────
    public function getBarangayNameAttribute(): string
    {
        return $this->barangay?->name ?? '';
    }

    // ── Avatar URL accessor ───────────────────────────────────
    public function getAvatarUrlAttribute(?string $value): ?string
    {
        if (!$value) {
            return null;
        }

        if (str_contains($value, '/storage/')) {
            return '/storage/' . Str::after($value, '/storage/');
        }

        return $value;
    }

    // ── Avatar / Initials ─────────────────────────────────────
    public function getAvatarAttribute(): string
    {
        return $this->avatar_url
            ?? "https://ui-avatars.com/api/?name=" . urlencode($this->full_name) . "&background=667eea&color=fff";
    }

    public function getInitialsAttribute(): string
    {
        $parts = explode(' ', trim($this->full_name ?? ''));
        return strtoupper(
            collect($parts)->filter()->map(fn($p) => $p[0])->take(2)->implode('')
        );
    }

    // ── Archive ───────────────────────────────────────────────
    public function archive()
    {
        $this->update(['is_archived' => true, 'deleted_at' => now()]);
    }
}