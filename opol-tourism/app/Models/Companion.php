<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Companion extends Model
{
    use HasUuids;

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'tourist_id',
        'type',
        'name',
        'sex',
        'origin',
        'country',
        'member_ids',
        'last_used_at',
    ];

    protected $casts = [
        'member_ids'   => 'array',
        'last_used_at' => 'datetime',
    ];

    public function tourist()
    {
        return $this->belongsTo(Profile::class, 'tourist_id');
    }

    // Members of a 'group' row — resolves member_ids into actual Companion (person) rows.
    public function members()
    {
        if ($this->type !== 'group' || empty($this->member_ids)) {
            return collect();
        }

        return self::whereIn('id', $this->member_ids)->get();
    }

    public function scopeForTourist($query, $touristId)
    {
        return $query->where('tourist_id', $touristId);
    }

    public function scopeRecent($query)
    {
        return $query->orderByDesc('last_used_at')->orderByDesc('created_at');
    }
}