<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Barangay extends Model
{
    // Regular auto-increment integer ID — remove UUID stuff entirely
    public $incrementing = true;
    protected $keyType   = 'int';

    protected $fillable = [
        'name',
        'is_active',
        'display_order',
    ];

    protected $casts = [
        'is_active'     => 'boolean',
        'display_order' => 'integer',
        'created_at'    => 'datetime',
        'updated_at'    => 'datetime',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('display_order')->orderBy('name');
    }

    public function touristAttractions()
    {
        return $this->hasMany(TouristAttraction::class, 'barangay_id', 'id');
    }

    public function services()
    {
        return $this->hasMany(Service::class, 'barangay_id', 'id');
    }

    public function products()
    {
        return $this->hasMany(Product::class, 'barangay_id', 'id');
    }

    public function users()
    {
        return $this->hasMany(User::class, 'barangay_id', 'id');
    }

    public function activate()
    {
        $this->update(['is_active' => true]);
    }

    public function deactivate()
    {
        $this->update(['is_active' => false]);
    }
}