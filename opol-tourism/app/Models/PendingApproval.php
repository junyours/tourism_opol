<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class PendingApproval extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';

    protected $table = 'pending_approvals';

    protected $fillable = [
        'id', 'entity_type', 'entity_id', 'submitted_by',
        'submitted_at', 'status', 'reviewed_by', 'reviewed_at',
        'rejection_reason', 'data',
    ];

    protected $casts = [
        'data'         => 'array',
        'submitted_at' => 'datetime',
        'reviewed_at'  => 'datetime',
        'created_at'   => 'datetime',
        'updated_at'   => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = Str::uuid();
            }
            if (empty($model->submitted_at)) {
                $model->submitted_at = now();
            }
            if (empty($model->status)) {
                $model->status = 'pending';
            }
        });
    }

    public function submitter()
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeByEntityType($query, $type)
    {
        return $query->where('entity_type', $type);
    }

    public function approve($reviewerId)
    {
        $this->update([
            'status'      => 'approved',
            'reviewed_by' => $reviewerId,
            'reviewed_at' => now(),
        ]);
    }

    public function reject($reviewerId, $reason = null)
    {
        $this->update([
            'status'           => 'rejected',
            'reviewed_by'      => $reviewerId,
            'reviewed_at'      => now(),
            'rejection_reason' => $reason,
        ]);
    }
}