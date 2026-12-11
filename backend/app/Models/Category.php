<?php

namespace App\Models;

use App\Services\Media\ImageStore;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Category extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'name_ar', 'slug', 'description', 'description_ar', 'image_url', 'sort_order'];

    /** Stored image path → the address browsers load (older records may still hold a link). */
    protected function imageUrl(): Attribute
    {
        return Attribute::get(fn (?string $value) => ImageStore::url($value));
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }
}
