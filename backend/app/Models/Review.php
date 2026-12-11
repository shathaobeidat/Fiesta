<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

/**
 * A customer's rating of a booked service.
 *
 * Soft deletion is how an admin hides an inappropriate review: the row
 * (and its history) stays in the database but is excluded from normal queries.
 */
class Review extends Model
{
    use SoftDeletes;

    protected $fillable = ['order_item_id', 'customer_id', 'service_id', 'rating', 'comment'];

    /**
     * Business rule enforced on the backend for every way a review can be created:
     * only the customer who booked the service, for that same service,
     * and only once the booking is delivered or cancelled. Fake reviews are impossible by design.
     */
    protected static function booted(): void
    {
        static::saving(function (Review $review) {
            $item = OrderItem::with('order')->find($review->order_item_id);

            $isValid = $item
                && $item->order
                && in_array($item->order->status, Order::REVIEWABLE_STAGES, true)
                && (int) $item->order->customer_id === (int) $review->customer_id
                && (int) $item->service_id === (int) $review->service_id;

            if (! $isValid) {
                throw ValidationException::withMessages([
                    'order_item_id' => __('A review can only be left by the customer who booked this service, once it is delivered or cancelled.'),
                ]);
            }
        });
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id')->withTrashed();
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class)->withTrashed();
    }
}
