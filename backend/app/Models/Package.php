<?php

namespace App\Models;

use App\Services\Media\ImageStore;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * type "fiesta": admin-curated fixed package (booked as separate per-service bookings).
 * type "ai":     an AI Planner option (basic / medium / premium) for one customer.
 */
class Package extends Model
{
    use SoftDeletes;

    public const TYPE_FIESTA = 'fiesta';
    public const TYPE_AI = 'ai';

    protected $fillable = [
        'type', 'created_by_user_id', 'customer_id', 'name', 'name_ar', 'description', 'description_ar',
        'image_url', 'event_type_id', 'event_date', 'guest_count', 'budget', 'level', 'price',
        'available_dates', 'planner_details',
    ];

    /** Stored image path → the address browsers load (older records may still hold a link). */
    protected function imageUrl(): Attribute
    {
        return Attribute::get(fn (?string $value) => ImageStore::url($value));
    }

    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'budget' => 'decimal:3',
            'price' => 'decimal:3',
            'available_dates' => 'array',
            'planner_details' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function scopeCurated(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_FIESTA)->where('is_active', true);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function eventType(): BelongsTo
    {
        return $this->belongsTo(EventType::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PackageItem::class);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }
}
