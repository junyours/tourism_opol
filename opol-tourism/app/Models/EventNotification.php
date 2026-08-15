<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class EventNotification extends Model
{
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = ['event_id', 'tourist_id', 'notified_at', 'event_day_notified_at'];

    protected $casts = [
        'notified_at' => 'datetime',
        'event_day_notified_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($row) {
            if (empty($row->id)) $row->id = (string) Str::uuid();
        });
    }

    public function event()
    {
        return $this->belongsTo(Event::class);
    }
}