<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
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
 * images = the photos' links, primary first (from service_images).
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
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:3',
            'options' => 'array',
            'inclusions' => 'array',
            // Details page (config/fiesta_services.php lists the keys per category).
            'specifications' => 'array',
            'choice_groups' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /** Photos are always loaded with the service (a service is shown with its pictures). */
    protected $with = ['serviceImages'];

    /** Booked by the hour because of its category (e.g. photography). */
    public function isHourly(): bool
    {
        return in_array($this->category?->slug, config('fiesta.hourly_categories', []), true);
    }

    /** The photos' links, primary first: the same list the site always used. */
    public function getImagesAttribute(): array
    {
        return $this->serviceImages->map->url()->values()->all();
    }

    public function serviceImages(): HasMany
    {
        return $this->hasMany(ServiceImage::class)->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('id');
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

    /** One rule set per service (unique service_id). */
    public function rule(): HasOne
    {
        return $this->hasOne(ServiceRule::class);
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
