<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GeneratedReport extends Model
{
    protected $table = 'generated_reports';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'id',
        'title',
        'type',
        'format',
        'filters',
        'file_name',
        'file_url',
        'file_size',
        'generated_by',
    ];

    protected $casts = [
        'filters' => 'array',
    ];

    public function generator()
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function getTypeLabelAttribute(): string
    {
        return match($this->type) {
            'visitors'     => 'Visitor Report',
            'spots'        => 'Spot Performance',
            'demographics' => 'Demographics',
            'bookings'     => 'Bookings Report',
            'salary'       => 'Salary Report',
            default        => ucfirst($this->type),
        };
    }

    public function getFormatIconAttribute(): string
    {
        return match($this->format) {
            'pdf'   => 'bi-file-earmark-pdf text-danger',
            'excel' => 'bi-file-earmark-excel text-success',
            default => 'bi-file-earmark',
        };
    }

    public function getFileSizeFormattedAttribute(): string
    {
        if (!$this->file_size) return '—';
        if ($this->file_size < 1024) return $this->file_size . ' B';
        if ($this->file_size < 1048576) return round($this->file_size / 1024, 1) . ' KB';
        return round($this->file_size / 1048576, 1) . ' MB';
    }
}
