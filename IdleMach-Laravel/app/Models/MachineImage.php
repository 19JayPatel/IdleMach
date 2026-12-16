<?php

namespace App\Models;

use App\Models\Machine;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * User-editable: is_primary and sort_order.
 * Server-assigned: machine_id and image_path (the stored upload result).
 */
#[Fillable([
    'is_primary',
    'sort_order',
])]
class MachineImage extends Model
{
    /**
     * Disk used for owner-managed machine images.
     * Private disk prevents direct public URL access; images are served through
     * an authorized controller route.
     */
    public const DISK = 'local';

    /**
     * Legacy public disk used by Step 2.1 before F-02 hardening.
     * Kept for read compatibility only; new uploads are never stored here.
     */
    public const LEGACY_PUBLIC_DISK = 'public';

    /**
     * Maximum number of images a single machine may store.
     */
    public const MAX_IMAGES = 5;

    /**
     * Maximum size of an individual image in kilobytes (5 MB).
     */
    public const MAX_SIZE_KB = 5120;

    /** Maximum accepted image width in pixels. */
    public const MAX_WIDTH = 4096;

    /** Maximum accepted image height in pixels. */
    public const MAX_HEIGHT = 4096;

    /** Maximum accepted total pixel count (width * height). */
    public const MAX_PIXELS = 16777216; // 4096 * 4096

    /**
     * Accepted server-detected MIME types mapped to safe file extensions.
     *
     * @var array<string, string>
     */
    public const ALLOWED_MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * MIME types accepted for upload validation.
     *
     * @return list<string>
     */
    public static function allowedMimeTypes(): array
    {
        return array_keys(self::ALLOWED_MIME_EXTENSIONS);
    }

    public static function allowedMimesRule(): string
    {
        return 'mimes:jpg,jpeg,png,webp';
    }

    public static function allowedMimeTypesRule(): string
    {
        return 'mimetypes:'.implode(',', self::allowedMimeTypes());
    }

    public static function dimensionsRule(): string
    {
        return 'dimensions:max_width='.self::MAX_WIDTH.',max_height='.self::MAX_HEIGHT;
    }

    public static function uploadHelpText(): string
    {
        return 'JPEG, PNG, or WebP. Maximum 5 MB per image, up to '.self::MAX_IMAGES
            .' images per machine, and up to '.self::MAX_WIDTH.'x'.self::MAX_HEIGHT
            .' pixels (16 MP total).';
    }

    /**
     * Shared header/dimension/decodability check for create and existing-machine uploads.
     *
     * Dimension and pixel-count checks run before the full GD decode. The temporary
     * decoded image is released immediately; permanent storage uses a fresh decode
     * followed by re-encoding in storeUploadedFile().
     */
    public static function validationError(UploadedFile $file): ?string
    {
        $path = $file->getRealPath();

        if (! is_string($path) || $path === '' || ! is_file($path)) {
            return 'The selected image could not be processed. Please choose another file.';
        }

        $info = @getimagesize($path);

        if (! is_array($info)) {
            return 'Each image must be a valid, uncorrupted JPEG, PNG, or WebP image.';
        }

        $width = (int) ($info[0] ?? 0);
        $height = (int) ($info[1] ?? 0);
        $mime = $info['mime'] ?? null;

        if ($width <= 0 || $height <= 0 || ! is_string($mime) || ! in_array($mime, self::allowedMimeTypes(), true)) {
            return 'Each image must be a valid JPEG, PNG, or WebP image.';
        }

        if ($width > self::MAX_WIDTH || $height > self::MAX_HEIGHT) {
            return 'Each image must be no larger than '.self::MAX_WIDTH.'x'.self::MAX_HEIGHT.' pixels.';
        }

        if (($width * $height) > self::MAX_PIXELS) {
            return 'Each image must not exceed 16 megapixels (4096x4096 total).';
        }

        if (! self::canProcessMime($mime)) {
            Log::warning('Machine image upload rejected because GD support is unavailable.', [
                'mime' => $mime,
            ]);

            return 'Each image must be a valid, uncorrupted JPEG, PNG, or WebP image.';
        }

        $resource = self::createImageResource($mime, $path);

        if ($resource === false) {
            return 'Each image must be a valid, uncorrupted JPEG, PNG, or WebP image.';
        }

        try {
            $actualWidth = imagesx($resource);
            $actualHeight = imagesy($resource);

            if (
                $actualWidth !== $width
                || $actualHeight !== $height
                || $actualWidth <= 0
                || $actualHeight <= 0
                || $actualWidth > self::MAX_WIDTH
                || $actualHeight > self::MAX_HEIGHT
                || ($actualWidth * $actualHeight) > self::MAX_PIXELS
            ) {
                return 'Each image must be a valid, uncorrupted JPEG, PNG, or WebP image.';
            }
        } finally {
            self::destroyImageResource($resource);
        }

        return null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    /**
     * Order images by the primary flag, then the existing sort order, then ID.
     *
     * @param  Builder<MachineImage>  $query
     * @return Builder<MachineImage>
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public static function directoryFor(int $machineId): string
    {
        return 'machines/'.$machineId;
    }

    public static function isManagedPath(?string $path, int $machineId): bool
    {
        if (! is_string($path) || $path === '' || $machineId <= 0) {
            return false;
        }

        if (
            str_contains($path, "\0")
            || str_contains($path, '..')
            || str_contains($path, '\\')
            || str_starts_with($path, '/')
            || preg_match('/^[A-Za-z]:/', $path) === 1
        ) {
            return false;
        }

        return str_starts_with($path, self::directoryFor($machineId).'/');
    }

    public static function extensionFor(UploadedFile $file): ?string
    {
        return self::ALLOWED_MIME_EXTENSIONS[$file->getMimeType()] ?? null;
    }

    /**
     * Store one validated upload under the machine folder with a generated name.
     *
     * The image is fully decoded and re-encoded before storage; original uploaded
     * bytes are never copied into permanent storage.
     */
    public static function storeUploadedFile(Machine $machine, UploadedFile $file): ?string
    {
        $machineId = (int) $machine->getKey();

        if ($machineId <= 0) {
            return null;
        }

        $encoded = self::processUpload($file);

        if ($encoded === null) {
            return null;
        }

        $filename = Str::uuid()->toString().'.'.$encoded['extension'];
        $path = self::directoryFor($machineId).'/'.$filename;

        try {
            $stored = Storage::disk(self::DISK)->put($path, $encoded['bytes']);
        } catch (Throwable $exception) {
            Log::warning('Machine image storage failed.', [
                'machine_id' => $machineId,
                'path' => $path,
                'error' => $exception->getMessage(),
            ]);

            return null;
        }

        return $stored ? $path : null;
    }

    /**
     * Decode, validate, and re-encode an uploaded image.
     *
     * @return array{bytes:string,extension:string,mime:string}|null
     */
    public static function processUpload(UploadedFile $file): ?array
    {
        $mime = $file->getMimeType();
        $extension = is_string($mime) ? (self::ALLOWED_MIME_EXTENSIONS[$mime] ?? null) : null;

        if ($extension === null) {
            return null;
        }

        $realPath = $file->getRealPath();

        if (! is_string($realPath) || $realPath === '' || ! is_file($realPath)) {
            return null;
        }

        $imageInfo = @getimagesize($realPath);

        if (! is_array($imageInfo)) {
            return null;
        }

        $width = (int) ($imageInfo[0] ?? 0);
        $height = (int) ($imageInfo[1] ?? 0);
        $detectedMime = $imageInfo['mime'] ?? null;

        if ($width <= 0 || $height <= 0 || $detectedMime !== $mime) {
            return null;
        }

        if ($width > self::MAX_WIDTH || $height > self::MAX_HEIGHT) {
            return null;
        }

        if (($width * $height) > self::MAX_PIXELS) {
            return null;
        }

        if (! self::canProcessMime($mime)) {
            Log::warning('Machine image upload rejected because GD support is unavailable.', [
                'mime' => $mime,
            ]);

            return null;
        }

        $resource = self::createImageResource($mime, $realPath);

        if ($resource === false) {
            return null;
        }

        try {
            $actualWidth = imagesx($resource);
            $actualHeight = imagesy($resource);

            if (
                $actualWidth !== $width
                || $actualHeight !== $height
                || $actualWidth <= 0
                || $actualHeight <= 0
                || $actualWidth > self::MAX_WIDTH
                || $actualHeight > self::MAX_HEIGHT
                || ($actualWidth * $actualHeight) > self::MAX_PIXELS
            ) {
                return null;
            }

            return self::encodeImageResource($resource, $mime, $extension);
        } finally {
            self::destroyImageResource($resource);
        }
    }

    private static function canProcessMime(string $mime): bool
    {
        return match ($mime) {
            'image/jpeg' => function_exists('imagecreatefromjpeg') && function_exists('imagejpeg'),
            'image/png' => function_exists('imagecreatefrompng') && function_exists('imagepng'),
            'image/webp' => function_exists('imagecreatefromwebp') && function_exists('imagewebp'),
            default => false,
        };
    }

    /**
     * @return \GdImage|resource|false
     */
    private static function createImageResource(string $mime, string $path)
    {
        return match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => @imagecreatefromwebp($path),
            default => false,
        };
    }

    /**
     * @param  \GdImage|resource  $resource
     * @return array{bytes:string,extension:string,mime:string}|null
     */
    private static function encodeImageResource($resource, string $mime, string $extension): ?array
    {
        if ($mime === 'image/png' || $mime === 'image/webp') {
            imagealphablending($resource, false);
            imagesavealpha($resource, true);
        }

        $bufferLevel = ob_get_level();
        ob_start();

        try {
            $ok = match ($mime) {
                'image/jpeg' => imagejpeg($resource, null, 90),
                'image/png' => imagepng($resource, null, 6),
                'image/webp' => imagewebp($resource, null, 90),
                default => false,
            };
            $bytes = ob_get_clean();
        } catch (Throwable) {
            while (ob_get_level() > $bufferLevel) {
                ob_end_clean();
            }

            return null;
        }

        if (! $ok || ! is_string($bytes) || $bytes === '') {
            return null;
        }

        $encodedInfo = @getimagesizefromstring($bytes);

        if (! is_array($encodedInfo) || ($encodedInfo['mime'] ?? null) !== $mime) {
            return null;
        }

        return [
            'bytes' => $bytes,
            'extension' => $extension,
            'mime' => $mime,
        ];
    }

    /**
     * @param  \GdImage|resource  $resource
     */
    private static function destroyImageResource($resource): void
    {
        if ($resource instanceof \GdImage || is_resource($resource)) {
            imagedestroy($resource);
        }
    }

    /**
     * Delete a stored file only when it belongs to the machine's own folder.
     *
     * Returns true when the file is gone (including already missing files).
     */
    public static function deleteStoredPath(?string $path, int $machineId): bool
    {
        if (! self::isManagedPath($path, $machineId)) {
            return false;
        }

        $sawDisk = false;

        foreach (self::candidateDisks() as $diskName) {
            try {
                $disk = Storage::disk($diskName);
            } catch (Throwable) {
                continue;
            }

            $sawDisk = true;

            try {
                if (! $disk->exists($path)) {
                    continue;
                }

                if (! $disk->delete($path)) {
                    return false;
                }
            } catch (Throwable) {
                return false;
            }
        }

        return $sawDisk;
    }

    public static function createFor(Machine $machine, string $path, int $sortOrder, bool $isPrimary): self
    {
        $image = $machine->images()->make();

        $image->forceFill([
            'image_path' => $path,
            'is_primary' => $isPrimary,
            'sort_order' => $sortOrder,
        ])->save();

        return $image;
    }

    /**
     * Authorized application URL for the stored image.
     *
     * Returns the private image route (not a direct storage URL). The controller
     * enforces ownership/public-visibility rules. If the file is missing, returns
     * null so views can render a neutral placeholder.
     */
    public function url(): ?string
    {
        $machineId = (int) $this->machine_id;

        if (! self::isManagedPath($this->image_path, $machineId) || ! $this->exists) {
            return null;
        }

        if (self::resolveDiskForPath($this->image_path, $machineId) === null) {
            return null;
        }

        try {
            // Relative URL avoids APP_URL host mismatches (localhost vs 127.0.0.1)
            // that would drop the session cookie and break authorized image delivery.
            return route('machine-images.show', [
                'machine' => $machineId,
                'image' => $this->getKey(),
            ], false);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Determine which storage disk currently holds the image file.
     * Checks the private disk first, then the legacy public disk for
     * backward-compatible reads of pre-hardening records.
     */
    public static function resolveDiskForPath(?string $path, int $machineId): ?string
    {
        if (! self::isManagedPath($path, $machineId)) {
            return null;
        }

        foreach (self::candidateDisks() as $diskName) {
            try {
                if (Storage::disk($diskName)->exists($path)) {
                    return $diskName;
                }
            } catch (Throwable) {
                continue;
            }
        }

        return null;
    }

    /**
     * Candidate disks for read/delete compatibility.
     *
     * @return list<string>
     */
    public static function candidateDisks(): array
    {
        $disks = [self::DISK];

        if (self::LEGACY_PUBLIC_DISK !== self::DISK) {
            $disks[] = self::LEGACY_PUBLIC_DISK;
        }

        return array_values(array_unique($disks));
    }

    public static function mimeForManagedPath(string $path): ?string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => null,
        };
    }
}
