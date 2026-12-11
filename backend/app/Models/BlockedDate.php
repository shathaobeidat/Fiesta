<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A blocked date of a provider (vendor_id set: every service) or of one service (service_id set).
 * repeat_monthly = false: only blocked_date. true: the same day of every month from blocked_date
 * onward (months without that day, e.g. the 31st, are skipped). Paid bookings are never cancelled
 * by a block; the provider sees them before saving.
 */
class BlockedDate extends Model
{
    use SoftDeletes;

    protected $fillable = ['vendor_id', 'service_id', 'blocked_date', 'repeat_monthly', 'reason'];

    protected function casts(): array
    {
        return ['blocked_date' => 'date', 'repeat_monthly' => 'boolean'];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendor_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
