<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A service inside a package.
 * original_price = genuine service price; agreed_price = discounted package price.
 * provider_discount_share = % of the discount carried by the provider (Fiesta carries the rest).
 */
class PackageItem extends Model
{
    use SoftDeletes;

    protected $fillable = ['package_id', 'service_id', 'quantity', 'original_price', 'agreed_price', 'provider_discount_share'];

    protected function casts(): array
    {
        return [
            'original_price' => 'decimal:3',
            'agreed_price' => 'decimal:3',
            'provider_discount_share' => 'decimal:2',
        ];
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
