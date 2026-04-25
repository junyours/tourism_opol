<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Category extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'categories';

    protected $fillable = [
        'name',
        'description',
        'type',
        'icon',
        'color',
        'is_active',
        'is_archived',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_archived' => 'boolean',
        'deleted_at' => 'datetime',
    ];

    /**
     * Scope for active categories
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true)
                    ->where('is_archived', false);
    }

    /**
     * Scope for archived categories
     */
    public function scopeArchived($query)
    {
        return $query->where('is_archived', true);
    }

    /**
     * Scope by type
     */
    public function scopeByType($query, $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Archive the category
     */
    public function archive()
    {
        $this->update([
            'is_archived' => true,
            'deleted_at' => now(),
        ]);
    }

    /**
     * Restore the category
     */
    public function restore()
    {
        $this->update([
            'is_archived' => false,
            'deleted_at' => null,
        ]);
    }

    /**
     * Relationship: Tourist spots in this category
     */
    public function TouristAttractions()
    {
        return $this->hasMany(TouristAttraction::class, 'category_id');
    }

    /**
     * Relationship: Products in this category
     */
    public function products()
    {
        return $this->hasMany(Product::class, 'category_id');
    }

    /**
     * Get count of active tourist spots
     */
    public function getActiveSpotsCountAttribute()
    {
        return $this->TouristAttractions()
                    ->where('is_active', true)
                    ->where('is_archived', false)
                    ->count();
    }

    /**
     * Get count of active products
     */
    public function getActiveProductsCountAttribute()
    {
        return $this->products()
                    ->where('is_active', true)
                    ->where('is_archived', false)
                    ->count();
    }
}
