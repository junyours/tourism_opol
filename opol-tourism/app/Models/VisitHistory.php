<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VisitHistory extends Model
{
    protected $table = 'visit_history';

    protected $keyType = 'string';
    public $incrementing = false;

    // visit_history has no updated_at column, only created_at
    const UPDATED_AT = null;

    protected $fillable = [
        'id',
        'tourist_id',
        'tourist_spot_id',
        'visited_at',
        'check_in_method',
        'duration_minutes',
        'latitude',
        'longitude',
        'notes',
        'sex',
        'origin',
    ];

    protected $casts = [
        'visited_at'       => 'datetime',
        'created_at'       => 'datetime',
        'latitude'         => 'float',
        'longitude'        => 'float',
        'duration_minutes' => 'integer',
    ];

    // ── Relationships ─────────────────────────────────────────

    public function tourist()
    {
        return $this->belongsTo(Profile::class, 'tourist_id');
    }

    public function spot()
    {
        return $this->belongsTo(TouristAttraction::class, 'tourist_spot_id');
    }
}