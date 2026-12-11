<?php

namespace App\Models;

use App\Services\Media\ImageStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Customer, vendor and admin accounts. A vendor's business profile and
 * approval status are stored on the same row (there is no vendors table).
 */
class User extends Authenticatable
{
    use HasFactory, Notifiable, SoftDeletes;

    public const ROLE_CUSTOMER = 'customer';
    public const ROLE_VENDOR = 'vendor';
    public const ROLE_ADMIN = 'admin';

    /**
     * role, is_active and vendor_approval_status are deliberately NOT fillable:
     * they are only ever changed by explicit admin actions, never by mass assignment.
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'business_name',
        'business_name_ar',
        'business_description',
        'business_description_ar',
        'business_address',
        'business_city',
        'business_logo',
        'avatar',
        'delivery_zones',
        'max_daily_bookings',
        'max_weekly_bookings',
        'advance_notice_days',
        'portfolio',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            // Provider delivery areas: [{"area":"Abdoun","area_ar":"عبدون","fee":3.000}]
            'delivery_zones' => 'array',
            // Provider-wide booking limits (NULL = no limit). Set by the provider.
            'max_daily_bookings' => 'integer',
            'max_weekly_bookings' => 'integer',
            // Advance notice for every service ("All services" rule); the stricter of this and the service's wins.
            'advance_notice_days' => 'integer',
            // Photos of past work: stored image paths (older sample data may hold links). Shown on the public profile.
            'portfolio' => 'array',
        ];
    }

    /*
     * Images are stored paths (ImageStore); these give the addresses browsers load.
     * business_logo_url keeps the name the API has always used.
     */
    public function getBusinessLogoUrlAttribute(): ?string
    {
        return ImageStore::url($this->business_logo);
    }

    public function getAvatarUrlAttribute(): ?string
    {
        return ImageStore::url($this->avatar);
    }

    /** @return array<string> */
    public function getPortfolioUrlsAttribute(): array
    {
        return array_values(array_filter(array_map(fn ($p) => ImageStore::url($p), $this->portfolio ?? [])));
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isVendor(): bool
    {
        return $this->role === self::ROLE_VENDOR;
    }

    public function isCustomer(): bool
    {
        return $this->role === self::ROLE_CUSTOMER;
    }

    // ---- Scopes -------------------------------------------------------------

    public function scopeCustomers(Builder $query): Builder
    {
        return $query->where('role', self::ROLE_CUSTOMER);
    }

    public function scopeVendors(Builder $query): Builder
    {
        return $query->where('role', self::ROLE_VENDOR);
    }

    /** Providers customers may see: approved and active (same rule as Service::bookable). */
    public function scopePublicVendors(Builder $query): Builder
    {
        return $query->where('role', self::ROLE_VENDOR)
            ->where('is_active', true)
            ->where('vendor_approval_status', 'approved');
    }

    // ---- Relationships ------------------------------------------------------

    /** Services published by this vendor. */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class, 'vendor_id');
    }

    /** Service bookings made by this customer (one order = one booking). */
    public function customerOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'customer_id');
    }

    /** Admin pages call a customer's bookings "checkouts" (same as customerOrders). */
    public function checkouts(): HasMany
    {
        return $this->customerOrders();
    }

    /** Service bookings this provider must fulfil. */
    public function vendorOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'vendor_id');
    }

    public function vendorTransactions(): HasMany
    {
        return $this->hasMany(FinancialTransaction::class, 'vendor_id');
    }

    public function blockedDates(): HasMany
    {
        return $this->hasMany(BlockedDate::class, 'vendor_id');
    }

    public function cartItems(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'customer_id');
    }

    /** Reviews customers left on this provider's services (for the provider's rating). */
    public function providerReviews(): HasManyThrough
    {
        return $this->hasManyThrough(Review::class, Service::class, 'vendor_id', 'service_id');
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }
}
