<?php

namespace App\Services\Media;

use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Fiesta's one way of storing images (2026-12-11): uploaded files on the public disk
 * (storage/app/public, served at /storage), in a folder per purpose, with a random unique name.
 * The database keeps the relative path (e.g. "providers/12/logo/Ab3….webp").
 *
 * Folders:  services/{service id}  · providers/{user id}/logo  · providers/{user id}/portfolio
 *           avatars/{user id}  · categories/{id}  · packages/{id}  · event-types/{id}
 *
 * Older records may still hold a full https link (sample data from before uploads existed);
 * those keep working through url() and are never deleted from anywhere.
 * A stored file is deleted only when no record points to it any more (deleteIfUnused).
 */
class ImageStore
{
    public const DISK = 'public';
    public const MAX_KB = 5120;
    public const MIMES = 'jpg,jpeg,png,webp';

    /** Validation rules for one uploaded image. */
    public static function rules(bool $required = true): array
    {
        return [$required ? 'required' : 'nullable', 'file', 'image', 'mimes:'.self::MIMES, 'max:'.self::MAX_KB];
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }

    /** Saves the file under $folder with a random name; returns the relative path. */
    public static function store(UploadedFile $file, string $folder): string
    {
        $path = $file->store(trim($folder, '/'), self::DISK);
        if (! $path) {
            throw ValidationException::withMessages(['image' => __('The photo could not be saved. Please try again.')]);
        }

        return $path;
    }

    /** True for a file Fiesta stores (false for an older photo given as a link, or nothing). */
    public static function isStored(?string $path): bool
    {
        return is_string($path) && $path !== '' && ! preg_match('#^(https?://|/)#i', $path);
    }

    /** The address a browser loads: /storage/… for stored files (same origin), the link itself for older photos. */
    public static function url(?string $path): ?string
    {
        if (! is_string($path) || $path === '') {
            return null;
        }

        return self::isStored($path) ? '/storage/'.$path : $path; // a link, or an address already starting with /
    }

    /** Deletes a stored file unless another record still points to it. Links are never touched. */
    public static function deleteIfUnused(?string $path): void
    {
        if (! self::isStored($path) || self::isReferenced($path)) {
            return;
        }
        self::disk()->delete($path);
    }

    /** Whether any record still uses this path (service photos, provider logos/portfolios, avatars, categories, packages). */
    public static function isReferenced(string $path): bool
    {
        // Service photos and portfolios are JSON lists; the path is quoted inside them.
        $quoted = '%'.addcslashes(json_encode($path), '%_\\').'%';
        if (DB::table('services')->where('images', 'like', $quoted)->exists()) {
            return true;
        }
        if (User::withTrashed()->where('business_logo', $path)->orWhere('avatar', $path)->exists()) {
            return true;
        }
        if (DB::table('categories')->where('image_url', $path)->exists() || DB::table('packages')->where('image_url', $path)->exists()
            || DB::table('event_types')->where('image_url', $path)->exists()) {
            return true;
        }

        return DB::table('users')->where('portfolio', 'like', $quoted)->exists();
    }
}
