<?php

namespace App\Models;

use App\Services\Media\ImageStore;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class EventType extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'name_ar', 'slug', 'description', 'description_ar'];

    /** Stored image path → the address browsers load (older records may hold a link). */
    protected function imageUrl(): Attribute
    {
        return Attribute::get(fn (?string $value) => ImageStore::url($value));
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'service_event_types')
            ->using(ServiceEventType::class)
            ->wherePivotNull('deleted_at')
            ->withTimestamps();
    }

    public function packages(): HasMany
    {
        return $this->hasMany(Package::class);
    }
}
