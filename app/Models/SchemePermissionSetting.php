<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchemePermissionSetting extends Model
{
    protected $table = 'scheme_permission_settings';

    protected $guarded = [];

    protected $casts = [
        'is_restricted' => 'integer',
        'is_active' => 'boolean',
        'rural_urban' => 'integer',
        'valid_from' => 'datetime',
        'valid_to' => 'datetime',
    ];

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(Scheme::class, 'scheme_id');
    }

    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class, 'permission_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class, 'district_id');
    }

    public function subdivision(): BelongsTo
    {
        return $this->belongsTo(Subdivision::class, 'subdivision_id');
    }

    public function block(): BelongsTo
    {
        return $this->belongsTo(Block::class, 'block_id');
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class, 'municipality_id');
    }

    public function panchayat(): BelongsTo
    {
        return $this->belongsTo(Panchayat::class, 'gp_id');
    }

    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class, 'ward_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeWithinDateWindow(Builder $query, ?Carbon $now = null): Builder
    {
        $current = ($now ?? Carbon::now())->toDateTimeString();

        return $query
            ->where(function (Builder $q) use ($current) {
                $q->whereNull('valid_from')->orWhere('valid_from', '<=', $current);
            })
            ->where(function (Builder $q) use ($current) {
                $q->whereNull('valid_to')->orWhere('valid_to', '>=', $current);
            });
    }
}
