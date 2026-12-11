<?php

namespace App\Models;

use App\Services\Media\ImageStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A provider's service.
 *
 * pricing_method decides how `price` becomes a total:
 *  fixed      → price
 *  per_item   → price × quantity
 *  per_person → price × guest_count
 *  package    → price (one package of the service)
 *  duration   → price × hours
 * Photography (config fiesta.hourly_categories) is always booked by the hour: price = hourly rate.
 * images = stored photo paths (JSON), the first one is the primary photo; image_urls = their addresses.
 * Booking rules live on the service (2026-12-11): min_quantity / max_quantity, advance_notice_days,
 * daily_limit / weekly_limit (null = no cap; the week runs Saturday to Friday).
 * options = paid add-ons: [{"key","name","name_ar","price"}]
 * inclusions = what is included: [{"en","ar"}]
 */
class Service extends Model
{
    use SoftDeletes;

    public const PRICING_METHODS = ['fixed', 'per_item', 'per_person', 'package', 'duration'];

    protected $fillable = [
        'vendor_id', 'category_id', 'name', 'name_ar', 'description', 'description_ar',
        'price', 'pricing_method', 'options', 'inclusions', 'specifications', 'choice_groups',
        'images', 'min_quantity', 'max_quantity', 'advance_notice_days', 'daily_limit', 'weekly_limit',
    ];

    /** New services: 1 to 1, booked at least a day ahead, no daily or weekly cap. */
    protected $attributes = ['min_quantity' => 1, 'max_quantity' => 1, 'advance_notice_days' => 1];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:3',
            'options' => 'array',
            'inclusions' => 'array',
            // Details page (config/fiesta_services.php lists the keys per category).
            'specifications' => 'array',
            'choice_groups' => 'array',
            'images' => 'array',
            'min_quantity' => 'integer',
            'max_quantity' => 'integer',
            'advance_notice_days' => 'integer',
            'daily_limit' => 'integer',
            'weekly_limit' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** Booked by the hour because of its category (e.g. photography). */
    public function isHourly(): bool
    {
        return in_array($this->category?->slug, config('fiesta.hourly_categories', []), true);
    }

    /** Stored photo paths, primary first (an empty list when there are none). */
    public function imagePaths(): array
    {
        return array_values(array_filter($this->images ?? [], 'is_string'));
    }

    /** The photos' addresses, primary first: what every page shows. */
    public function getImageUrlsAttribute(): array
    {
        return array_map(fn (string $p) => ImageStore::url($p), $this->imagePaths());
    }

    /** Visible to customers: active service, active category, active and approved provider. */
    public function scopeBookable(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->whereHas('category', fn (Builder $q) => $q->where('is_active', true))
            ->whereHas('vendor', fn (Builder $q) => $q
                ->where('is_active', true)
                ->where('vendor_approval_status', 'approved'));
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendor_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function eventTypes(): BelongsToMany
    {
        return $this->belongsToMany(EventType::class, 'service_event_types')
            ->using(ServiceEventType::class)
            ->wherePivotNull('deleted_at')
            ->withTimestamps();
    }

    public function blockedDates(): HasMany
    {
        return $this->hasMany(BlockedDate::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }
}
