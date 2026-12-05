<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One order = one independent service booking:
 * one customer, one provider (vendor_id), one service line (order_items),
 * its own Stripe payment attempts, its own commission snapshot.
 *
 * Two separate states:
 *  - status          → fulfillment (what is happening with the service)
 *  - payment_status  → money (pending / paid / failed / refunded)
 *
 * Bookings paid together in one Stripe Checkout share the same checkout_group.
 */
class Order extends Model
{
    use SoftDeletes;

    public const STATUS_PENDING_PAYMENT = 'pending_payment';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_PREPARING = 'preparing';
    public const STATUS_READY = 'ready';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_CANCELLED = 'cancelled';

    /** Stages in which a paid booking can still be cancelled (with a full refund). */
    public const CANCELLABLE_STAGES = ['confirmed', 'preparing', 'ready'];

    /** Fulfillment stages after payment, in the order they happen. */
    public const FULFILLMENT_STAGES = ['confirmed', 'preparing', 'ready', 'in_progress', 'completed'];

    /** Each status change stamps its own timestamp column (used for the customer timeline). */
    public const STAGE_TIMESTAMPS = [
        'confirmed' => 'confirmed_at',
        'preparing' => 'preparing_at',
        'ready' => 'ready_at',
        'in_progress' => 'in_progress_at',
        'completed' => 'completed_at',
    ];

    public const PAYMENT_STATUSES = ['pending', 'paid', 'failed', 'refunded'];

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
            'expires_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'preparing_at' => 'datetime',
            'ready_at' => 'datetime',
            'in_progress_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    // ---- Scopes -------------------------------------------------------------

    /**
     * Bookings that occupy capacity. Approved rule (2026-12-02): a slot is taken ONLY by a
     * successful payment. The bag and an open Stripe page reserve nothing.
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

    /** Stripe payment attempts (failed and successful). */
    public function paymentAttempts(): HasMany
    {
        return $this->transactions()->where('type', FinancialTransaction::TYPE_CUSTOMER_PAYMENT);
    }

    // ---- Helpers ------------------------------------------------------------

    public function isPaid(): bool
    {
        return $this->payment_status === 'paid';
    }

    /** Created at checkout but never paid (its payment page may have expired). Reserves nothing. */
    public function isAwaitingPayment(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING_PAYMENT, self::STATUS_EXPIRED], true)
            && in_array($this->payment_status, ['pending', 'failed'], true);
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
