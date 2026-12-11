<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One order = one independent, PAID service booking (lifecycle approved 2026-12-11):
 * it is created only when Stripe confirms the payment. Until then the lines stay in the bag
 * and the payment page is a CheckoutAttempt.
 *
 * one customer, one provider (vendor_id), one service line (order_items),
 * its own Stripe payment attempts, its own commission snapshot.
 *
 * Two separate states:
 *  - status          → fulfillment: active → prepare → ready → delivered, or cancelled
 *                      (provider: Pending to prepare → Active booking → Ready → Delivered;
 *                       customer: Upcoming → Preparing → Ready → Delivered)
 *  - payment_status  → money: paid, or refunded (after a cancellation)
 *
 * Bookings paid together in one Stripe Checkout share the same checkout_group.
 */
class Order extends Model
{
    use SoftDeletes;

    /** Paid and waiting to be prepared (the default for every newly paid booking). */
    public const STATUS_ACTIVE = 'active';
    public const STATUS_PREPARE = 'prepare';
    public const STATUS_READY = 'ready';
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_CANCELLED = 'cancelled';

    /** Stages still to be fulfilled; a paid booking can be cancelled (with a full refund) only in these. */
    public const CANCELLABLE_STAGES = ['active', 'prepare', 'ready'];

    /** Fulfillment stages after payment, in the order they happen. */
    public const FULFILLMENT_STAGES = ['active', 'prepare', 'ready', 'delivered'];

    /** The customer can review a booking once it is over: delivered or cancelled. */
    public const REVIEWABLE_STAGES = ['delivered', 'cancelled'];

    /** Each status change stamps its own timestamp column (used for the customer timeline). */
    public const STAGE_TIMESTAMPS = [
        'active' => 'active_at',
        'prepare' => 'prepare_at',
        'ready' => 'ready_at',
        'delivered' => 'delivered_at',
    ];

    public const PAYMENT_STATUSES = ['paid', 'refunded'];

    /**
     * Money, status and timestamp columns are NOT fillable:
     * they are only set by the backend booking/payment services, never from request input.
     */
    protected $fillable = ['customer_id', 'event_address', 'delivery_area', 'notes'];

    protected function casts(): array
    {
        return [
            'delivery_fee' => 'decimal:3',
            'subtotal' => 'decimal:3',
            'discount_amount' => 'decimal:3',
            'provider_discount_amount' => 'decimal:3',
            'total_amount' => 'decimal:3',
            'commission_rate' => 'decimal:2',
            'commission_amount' => 'decimal:3',
            'paid_at' => 'datetime',
            'active_at' => 'datetime',
            'prepare_at' => 'datetime',
            'ready_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    // ---- Scopes -------------------------------------------------------------

    /**
     * Bookings that occupy capacity: every booking that is going ahead (all bookings are paid;
     * cancelled ones free their time). The bag and an open Stripe page reserve nothing.
     */
    public function scopeHoldingCapacity(Builder $query): Builder
    {
        return $query->whereIn('status', self::FULFILLMENT_STAGES)->where('payment_status', 'paid');
    }

    // ---- Relationships ------------------------------------------------------

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id')->withTrashed();
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendor_id')->withTrashed();
    }

    /** The single service line of this booking. */
    public function item(): HasOne
    {
        return $this->hasOne(OrderItem::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(FinancialTransaction::class);
    }

    /** The provider's share of this booking (one vendor_earning row per paid booking). */
    public function vendorEarning(): HasOne
    {
        return $this->hasOne(FinancialTransaction::class)->where('type', FinancialTransaction::TYPE_VENDOR_EARNING);
    }

    /** Refunds to the customer (a cancellation creates one; it stays "pending" until Stripe confirms). */
    public function refunds(): HasMany
    {
        return $this->hasMany(FinancialTransaction::class)->where('type', FinancialTransaction::TYPE_REFUND);
    }

    /** The customer's Stripe payment for this booking (a booking exists only once paid). */
    public function payments(): HasMany
    {
        return $this->transactions()->where('type', FinancialTransaction::TYPE_CUSTOMER_PAYMENT);
    }

    // ---- Helpers ------------------------------------------------------------

    public function isPaid(): bool
    {
        return $this->payment_status === 'paid';
    }

    /** Timeline for the customer: each stage, whether it was reached, and when. */
    public function timeline(): array
    {
        return collect(self::STAGE_TIMESTAMPS)
            ->map(fn (string $column, string $stage) => [
                'status' => $stage,
                'at' => $this->{$column}?->toIso8601String(),
                'reached' => $this->{$column} !== null,
            ])
            ->values()
            ->all();
    }
}
