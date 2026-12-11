<?php

namespace App\Models;

use App\Services\Media\ImageStore;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One photo of a service (2026-12-11). Uploaded photos live on the public disk under
 * services/{service_id}/ with a unique generated name; older photos may still be full links.
 * The primary photo is the service's cover everywhere on the site.
 * Storage, addresses and safe deletion go through ImageStore, like every image in Fiesta.
 */
class ServiceImage extends Model
{
    public const DISK = ImageStore::DISK;

    protected $fillable = ['service_id', 'path', 'original_name', 'mime_type', 'size', 'is_primary', 'sort_order'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean', 'size' => 'integer', 'sort_order' => 'integer'];
    }

    public static function disk(): Filesystem
    {
        return ImageStore::disk();
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** True for a file Fiesta stores (false for an older photo given as a link). */
    public function isStoredFile(): bool
    {
        return ImageStore::isStored($this->path);
    }

    public function url(): string
    {
        return ImageStore::url($this->path);
    }

    /** Removes the stored file unless something else still uses it (links are left alone). */
    public function deleteFile(): void
    {
        ImageStore::deleteIfUnused($this->path);
    }
}
