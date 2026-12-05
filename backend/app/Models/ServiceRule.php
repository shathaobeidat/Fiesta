<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Booking limits of one service.
 * weekly_slots: [{"day":"sat","start":"16:00","end":"20:00","capacity":2}]
 * A booking must fit a slot with free capacity AND stay within daily_limit and weekly_limit
 * (the week runs Saturday to Friday).
 */
class ServiceRule extends Model
{
    use SoftDeletes;

    public const DAYS = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'];

    protected $fillable = [
        'service_id', 'min_quantity', 'max_quantity', 'advance_notice_days',
        'daily_limit', 'weekly_limit', 'weekly_slots',
    ];

    protected function casts(): array
    {
        return [
            'min_quantity' => 'integer',
            'max_quantity' => 'integer',
            'advance_notice_days' => 'integer',
            'daily_limit' => 'integer',
            'weekly_limit' => 'integer',
            'weekly_slots' => 'array',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
