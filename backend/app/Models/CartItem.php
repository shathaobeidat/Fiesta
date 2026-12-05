<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A line in the customer's shopping bag (there is no carts table).
 * Prices are never stored here: the backend recalculates them at checkout.
 */
class CartItem extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id', 'item_type', 'service_id', 'package_id', 'quantity', 'event_date', 'start_time',
        'guest_count', 'delivery_area', 'event_address', 'options', 'choices', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'options' => 'array',
            'choices' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }
}
