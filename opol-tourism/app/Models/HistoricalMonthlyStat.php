<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HistoricalMonthlyStat extends Model
{
    protected $fillable = [
        'id',
        'year',
        'month',
        'male_count',
        'female_count',
        'opol_count',
        'misamis_oriental_count',
        'other_province_count',
        'foreign_count',
        'created_by',
    ];

    protected $keyType = 'string';
    public $incrementing = false;

    // Always male_count + female_count — never stored separately, so it
    // can never drift out of sync with the two numbers it represents.
    public function getTotalVisitorsAttribute(): int
    {
        return (int) $this->male_count + (int) $this->female_count;
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}