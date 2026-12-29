<?php

namespace App\Legacy;

use App\Models\Member;
use App\Rules\ProfilePhoto;
use App\Support\ProfilePhotoStorage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use Throwable;

/**
 * The Member photo copy (#1146). After a run commits, the photo each Legacy `Members` row names
 * is read from Legacy's upload tree (`legacy.files_path`) and stored as an uploaded one is, by
 * {@see ProfilePhotoStorage}: a square WebP on the public disk (ADR-0003, amendment 2026-07-02).
 *
 * A photo uploaded in v2 always wins. The file name tells the two apart: an upload has a random
 * UUID (version 4), an imported photo one made from its Legacy row and file (version 5). So the
 * import only ever replaces or removes its own photos, and knows one it already has. A photo
 * Legacy replaced has a new name or size, so it copies again; one Legacy removed goes from v2.
 *
 * It only reads Legacy's tree, and writes nothing there.
 */
final class MemberPhotos
{
    /** The report's line for the copy, in photos. */
    public const AREA = 'member_photos';

    /** The UUID version of an imported photo's file name. */
    private const IMPORTED_UUID_VERSION = 5;

    public function __construct(private readonly ProfilePhotoStorage $storage) {}

    /**
     * @param  array<int, array{memberId: int, filename: string}>  $photos  by v2 Member id: the Legacy MemberID and the file its row names
     */
    public function copy(Run $run, array $photos): void
    {
        $current = Member::query()->whereNotNull('photo_path')->toBase()->pluck('photo_path', 'id')->all();

        foreach (array_diff_key($current, $photos) as $id => $path) {
            if (self::isImported($path)) {
                $this->setPhoto($id, $path, null);
                $run->counts(self::AREA)->deleted++;
            }
        }

        $photos = array_filter($photos, fn (int $id) => ! isset($current[$id]) || self::isImported($current[$id]), ARRAY_FILTER_USE_KEY);
        $root = rtrim((string) config('legacy.files_path'), '/');

        if ($root === '' && $photos !== []) {
            $run->warn(self::AREA, 'LEGACY_FILES_PATH is not set: '.count($photos).' Member photos were not copied.');
        } else {
            foreach ($photos as $id => $photo) {
                $this->copyOne($run, $root, $id, $photo, $current[$id] ?? null);
            }
        }

        $this->deleteStrays();
    }

    /**
     * @param  array{memberId: int, filename: string}  $photo
     */
    private function copyOne(Run $run, string $root, int $id, array $photo, ?string $current): void
    {
        $label = "Member {$photo['memberId']}: the photo \"{$photo['filename']}\"";
        $relative = ltrim(str_replace('\\', '/', $photo['filename']), '/');
        $source = $root.'/'.$relative;

        if (in_array('..', explode('/', $relative), true) || ! is_file($source)) {
            $run->warn(self::AREA, "{$label} is not in the Legacy upload tree.");

            return;
        }

        try {
            $path = self::pathFor($photo['memberId'], $relative, (int) filesize($source));

            if ($current === $path && Storage::disk('public')->exists($path)) {
                $run->counts(self::AREA)->unchanged++;

                return;
            }

            // Checked before the decoder sees the file: Legacy took any file as a photo.
            if (! in_array(File::mimeType($source), ProfilePhoto::ALLOWED_MIMES, true)) {
                $run->warn(self::AREA, "{$label} is not a JPEG, PNG or WebP image: not copied.");

                return;
            }

            $this->storage->storeFile($source, $path);
            $this->setPhoto($id, $current, $path);
            $current === null ? $run->counts(self::AREA)->inserted++ : $run->counts(self::AREA)->updated++;
        } catch (Throwable $e) {
            report($e);
            $run->warn(self::AREA, "{$label} could not be copied. {$e->getMessage()}");
        }
    }

    /**
     * Point a Member at an imported photo, or at none, unless their photo changed since this copy
     * read it: a photo uploaded meanwhile stays.
     */
    private function setPhoto(int $id, ?string $from, ?string $to): void
    {
        Member::query()->toBase()->where('id', $id)->where('photo_path', $from)->update(['photo_path' => $to]);
    }

    /** Delete the imported photo files no Member has: replaced, removed, or their Member deleted. */
    private function deleteStrays(): void
    {
        $disk = Storage::disk('public');
        $imported = array_filter($disk->files(ProfilePhotoStorage::DIRECTORY), self::isImported(...));
        $used = Member::query()->whereNotNull('photo_path')->toBase()->pluck('photo_path')->all();

        $disk->delete(array_values(array_diff($imported, $used)));
    }

    /**
     * Where a Legacy photo is stored: the same path for the same file, every run. The photo has a
     * public URL, so the name is keyed with the app key and cannot be worked out from a MemberID.
     */
    private static function pathFor(int $memberId, string $relative, int $size): string
    {
        $secret = hash_hmac('sha256', "{$memberId}|{$size}|{$relative}", (string) config('app.key'));

        return ProfilePhotoStorage::DIRECTORY.'/'.Uuid::uuid5(Uuid::NAMESPACE_URL, $secret)->toString().'.webp';
    }

    private static function isImported(string $path): bool
    {
        return dirname($path) === ProfilePhotoStorage::DIRECTORY
            && Str::isUuid(basename($path, '.webp'), self::IMPORTED_UUID_VERSION);
    }
}
