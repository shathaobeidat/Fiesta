<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The service line of a booking (exactly one per order): what was booked and when.
 * Name, pricing method, prices and options are snapshots taken at booking time,
 * so later edits by the provider never change an existing booking.
 * The booking status lives on orders.status only.
 */
class OrderItem extends Model
{
    use SoftDeletes;

    /** Only set by the backend booking service, never from request input. */
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'unit_price_snapshot' => 'decimal:3',
            'total_price_snapshot' => 'decimal:3',
            'options_snapshot' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class)->withTrashed();
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class)->withTrashed();
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }
}
