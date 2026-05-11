<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProviderDocument extends Model
{
    protected $table = 'provider_documents';

    protected $fillable = [
        'id',
        'provider_id',
        'file_url',
        'file_name',
        'file_type',
    ];

    public $incrementing = false;
    protected $keyType = 'string';

    public function provider()
    {
        return $this->belongsTo(User::class, 'provider_id');
    }
}