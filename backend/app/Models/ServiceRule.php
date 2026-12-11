<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Booking limits of one service: quantities, advance notice, and daily_limit / weekly_limit
 * (the week runs Saturday to Friday; null = no cap). Weekly times were removed on 2026-12-11:
 * every day is open within Fiesta's working hours (config fiesta.working_hours).
 */
class ServiceRule extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'service_id', 'min_quantity', 'max_quantity', 'advance_notice_days',
        'daily_limit', 'weekly_limit',
    ];

    protected function casts(): array
    {
        return [
            'min_quantity' => 'integer',
            'max_quantity' => 'integer',
            'advance_notice_days' => 'integer',
            'daily_limit' => 'integer',
            'weekly_limit' => 'integer',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
