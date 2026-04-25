<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalaryRequest extends Model
{
    protected $table     = 'salary_requests';
    protected $keyType   = 'string';
    public $incrementing = false;

    protected $fillable = [
        'id', 'month', 'year', 'total_guides', 'total_amount',
        'status', 'submitted_at', 'received_at', 'notes', 'created_by',
    ];

    protected $casts = [
        'submitted_at' => 'datetime',
        'received_at'  => 'datetime',
        'total_amount' => 'decimal:2',
    ];

    public function items()     { return $this->hasMany(SalaryRequestItem::class, 'salary_request_id'); }
    public function createdBy() { return $this->belongsTo(User::class, 'created_by'); }

    public function getMonthNameAttribute()
    {
        return \Carbon\Carbon::create($this->year, $this->month)->format('F Y');
    }

    public function getStatusBadgeAttribute()
    {
        return match($this->status) {
            'draft'     => '<span class="badge bg-secondary">Draft</span>',
            'submitted' => '<span class="badge bg-primary">Submitted</span>',
            'received'  => '<span class="badge bg-info">Received</span>',
            'paid'      => '<span class="badge bg-success">Paid</span>',
            default     => '<span class="badge bg-secondary">' . $this->status . '</span>',
        };
    }
}

// ── SalaryRequestItem ──────────────────────────────────────────
class SalaryRequestItem extends Model
{
    protected $table     = 'salary_request_items';
    protected $keyType   = 'string';
    public $incrementing = false;
    public $timestamps   = false;

    protected $fillable = [
        'id', 'salary_request_id', 'tour_guide_id',
        'total_packages', 'total_earnings', 'is_paid', 'paid_at',
    ];

    protected $casts = [
        'is_paid'        => 'boolean',
        'paid_at'        => 'datetime',
        'total_earnings' => 'decimal:2',
    ];

    public function salaryRequest() { return $this->belongsTo(SalaryRequest::class, 'salary_request_id'); }
    public function tourGuide()     { return $this->belongsTo(User::class, 'tour_guide_id'); }
}
