<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class SchemeCapacity extends Model
{
    public const CAPACITY_FULL_SCHEME = 1;
    public const CAPACITY_LOCATION = 2;
    public const CAPACITY_USER = 3;

    public const ACTION_ENTRY = 0;
    public const ACTION_VERIFICATION = 1;
    public const ACTION_APPROVAL = 2;
    public const ACTION_MARKING = 3;

    public const ACTION_LABELS = [
        self::ACTION_ENTRY => 'Entry',
        self::ACTION_VERIFICATION => 'Verification',
        self::ACTION_APPROVAL => 'Approval',
        self::ACTION_MARKING => 'Marking',
    ];

    protected $table = 'scheme_capacities';

    protected $guarded = [];

    protected $casts = [
        'is_active' => 'boolean',
        'is_partially_open' => 'boolean',
        'extra_condition' => 'array',
        'valid_from' => 'datetime',
        'valid_to' => 'datetime',
    ];

    /**
     * Polymorphic relation
     * Scheme / District / Subdivision / Block / Municipality / Panchayat / Ward / User
     */
    public function modelable(): MorphTo
    {
        return $this->morphTo(
            name: 'modelable',
            type: 'model_type',
            id: 'model_id'
        );
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(Scheme::class, 'scheme_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopePartiallyOpen($query)
    {
        return $query->where('is_partially_open', true);
    }

    public function scopeStandardQuota($query)
    {
        return $query->where('is_partially_open', false);
    }

    public function scopeWithinDateWindow($query, ?Carbon $now = null)
    {
        $current = ($now ?? Carbon::now())->toDateTimeString();

        return $query
            ->where(function ($q) use ($current) {
                $q->whereNull('valid_from')->orWhere('valid_from', '<=', $current);
            })
            ->where(function ($q) use ($current) {
                $q->whereNull('valid_to')->orWhere('valid_to', '>=', $current);
            });
    }
}
