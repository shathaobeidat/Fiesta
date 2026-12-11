<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One Stripe payment page for some of a customer's bag lines (lifecycle approved 2026-12-11).
 * It holds the planned bookings (prices, times, snapshots) but reserves nothing and is not a
 * booking: the bag keeps its lines until the payment succeeds. Then the bookings are created
 * from `bookings` and the paid lines leave the bag.
 *
 * status: open (page open) → paid | expired (page closed unpaid) | failed (payment failed or replaced)
 * archive: unpaid bookings moved out of the bookings tables on 2026-12-11 (kept for the record).
 */
class CheckoutAttempt extends Model
{
    public const STATUS_OPEN = 'open';
    public const STATUS_PAID = 'paid';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_FAILED = 'failed';

    /** Only written by the checkout service, never from request input. */
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:3',
            'cart_item_ids' => 'array',
            'bookings' => 'array',
            'archive' => 'array',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id')->withTrashed();
    }
}
