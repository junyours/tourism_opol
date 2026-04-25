<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Product extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id', 'name', 'slug', 'description', 'category_id',
        'price', 'unit', 'stock_quantity', 'provider_id',
        'provider_type', 'barangay_id', 'location', 'locations',
        'image_url', 'images', 'contact_person', 'contact_phone',
        'contact_email', 'status', 'is_active', 'is_archived',
        'created_by', 'approved_by', 'approved_at',
        'latitude', 'longitude',
    ];

    protected $casts = [
        'barangay_id'    => 'integer',
        'images'         => 'array',
        'locations'      => 'array',
        'is_active'      => 'boolean',
        'is_archived'    => 'boolean',
        'approved_at'    => 'datetime',
        'created_at'     => 'datetime',
        'updated_at'     => 'datetime',
        'deleted_at'     => 'datetime',
        'price'          => 'decimal:2',
        'stock_quantity' => 'integer',
        'latitude'       => 'decimal:7',
        'longitude'      => 'decimal:7',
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
}