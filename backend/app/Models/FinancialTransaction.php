<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A recorded money movement.
 *  - customer_payment: one row per Stripe payment attempt (failed attempts stay recorded;
 *    the backend allows only one paid attempt per order)
 *  - platform_commission / vendor_earning: the split of a paid booking
 *  - vendor_payout: money transferred to a provider (settlement)
 *  - refund: money returned to a customer
 */
class FinancialTransaction extends Model
{
    use SoftDeletes;

    public const TYPE_CUSTOMER_PAYMENT = 'customer_payment';
    public const TYPE_PLATFORM_COMMISSION = 'platform_commission';
    public const TYPE_VENDOR_EARNING = 'vendor_earning';
    public const TYPE_VENDOR_PAYOUT = 'vendor_payout';
    public const TYPE_REFUND = 'refund';

    public const TYPES = ['customer_payment', 'platform_commission', 'vendor_earning', 'vendor_payout', 'refund'];
    public const STATUSES = ['pending', 'available', 'paid', 'failed'];

    /** Only written by backend payment services (Stripe webhook, payouts), never from request input. */
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:3',
            'paid_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withTrashed();
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendor_id')->withTrashed();
    }
}
