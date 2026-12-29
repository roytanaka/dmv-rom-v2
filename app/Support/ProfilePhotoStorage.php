<?php

namespace App\Support;

use App\Rules\ProfilePhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Imagick\Driver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use RuntimeException;

/**
 * The one place that turns an uploaded profile picture into a stored file, shared by
 * the self-service upload (#233), the replace/remove lifecycle (#234), the demo seeder
 * (#235) and the Legacy import (#1146) so all land identical files — public disk,
 * unguessable UUID name, square WebP.
 *
 * The photo lane is deliberately PUBLIC (webserver-served via `storage:link`), unlike
 * the gated Documents lane (ADR-0003 + amendment): a face is opt-in-by-uploading and
 * needs no per-fetch authorization, so it trades the controller round-trip for a plain
 * static URL. Unguessable UUID names + no directory indexing keep it non-enumerable.
 */
class ProfilePhotoStorage
{
    /**
     * The public-disk directory that holds every processed profile photo.
     */
    public const DIRECTORY = 'profile-photos';

    /**
     * Longest edge of the stored square, in pixels. One canonical size renders crisply
     * everywhere (profile header, directory row, roster) without per-surface variants.
     */
    private const SIZE = 512;

    /**
     * Process and store an uploaded image, returning its public-disk-relative path.
     *
     * The image is center-cropped to a {@see SIZE}px square, re-encoded to WebP (which
     * drops the source EXIF — no GPS or camera metadata survives), and written under a
     * random UUID name. Callers persist the returned path to `members.photo_path`.
     *
     * Format/size validation (reject HEIC, cap ~5 MB) happens upstream in the form
     * request ({@see ProfilePhoto}); by here the file is a known-good raster.
     */
    public function store(UploadedFile $file): string
    {
        $path = self::randomPath();
        $this->storeFile($file->getRealPath(), $path);

        return $path;
    }

    /**
     * {@see store()} for an image file already on disk, under a path the caller chooses: the
     * Legacy import names a photo so that it finds it again (#1146).
     */
    public function storeFile(string $source, string $path): void
    {
        $webp = (string) (new ImageManager(new Driver))
            ->decodePath($source)
            ->cover(self::SIZE, self::SIZE)
            ->encode(new WebpEncoder(quality: 82));

        $this->put($path, $webp);
    }

    /**
     * Store already-encoded WebP bytes under a random UUID name, returning the
     * public-disk-relative path — the same public-disk/UUID landing spot as
     * {@see store()}, but skips the decode/crop/re-encode step.
     *
     * The caller owns the bytes' provenance: this does no validation, unlike the
     * form-request-guarded {@see store()} path.
     */
    public function putWebp(string $webp): string
    {
        $path = self::randomPath();

        $this->put($path, $webp);

        return $path;
    }

    /** Write the bytes, or throw: the disk itself only answers false, and a Member would get a broken photo. */
    private function put(string $path, string $webp): void
    {
        if (! Storage::disk('public')->put($path, $webp)) {
            throw new RuntimeException("The photo could not be written to {$path}.");
        }
    }

    private static function randomPath(): string
    {
        return self::DIRECTORY.'/'.Str::uuid()->toString().'.webp';
    }

    /**
     * Unlink a previously stored photo from the public disk.
     *
     * Nulling `members.photo_path` alone would strand the bytes on disk under their
     * UUID URL; this removes them together. A null path is a no-op.
     */
    public function delete(?string $path): void
    {
        if ($path === null) {
            return;
        }

        Storage::disk('public')->delete($path);
    }
}
