<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    // Simple key-value accessors — reads/writes go straight to the DB
    // rather than caching, since settings are read rarely enough
    // (once per booking creation, once per admin page load) that the
    // extra query cost isn't worth the complexity of a cache
    // invalidation story for a single-admin-editable value.

    public static function get(string $key, $default = null)
    {
        $row = static::find($key);
        return $row?->value ?? $default;
    }

    public static function set(string $key, $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }
}