<?php

namespace App\Legacy;

use App\Legacy\Importers\DocumentImporter;
use App\Models\Document;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The document file copy (#1127, ADR-0030, ADR-0035 §5). After a run commits, each file a Legacy
 * document row names is copied from Legacy's upload tree (`legacy.files_path`) to the private
 * disk, unless v2 already holds it: same disk name, same size. A file Legacy replaced under the
 * same name has a new size, so it copies again. A file missing in Legacy is a warning; the
 * Document stays, and its download answers 404 until the file turns up.
 *
 * It only reads Legacy's tree, and writes nothing there.
 */
final class DocumentFiles
{
    /** The report's line for the copy: inserted = copied new, updated = copied again. */
    public const AREA = 'document_files';

    private const DISK = 'local';

    /**
     * @param  array<string, array{path: string, legacy: string, document: string}>  $files  by v2 storage path, from {@see DocumentImporter}
     */
    public function copy(Run $run, array $files): void
    {
        if ($files === []) {
            return;
        }

        $root = rtrim((string) config('legacy.files_path'), '/');

        if ($root === '') {
            $run->warn(self::AREA, 'LEGACY_FILES_PATH is not set: '.count($files).' document files were not copied.');

            return;
        }

        $disk = Storage::disk(self::DISK);
        $counts = $run->counts(self::AREA);
        $known = Document::query()->whereIn('storage_path', array_keys($files))->get(['storage_path', 'mime_type', 'size_bytes'])
            ->groupBy('storage_path');

        foreach ($files as $storagePath => $file) {
            $source = $root.'/'.$file['path'];

            if (! is_file($source)) {
                $run->warn(self::AREA, "Document {$file['document']}: the file \"{$file['legacy']}\" is not in the Legacy upload tree.");

                continue;
            }

            try {
                $size = (int) filesize($source);
                $present = $disk->exists($storagePath);

                if ($present && $disk->size($storagePath) === $size) {
                    $counts->unchanged++;
                } else {
                    $stream = fopen($source, 'rb');
                    $disk->writeStream($storagePath, $stream);
                    is_resource($stream) && fclose($stream);
                    $present ? $counts->updated++ : $counts->inserted++;
                }

                // A Document v2 just made (or one whose file was copied again) learns the file's type and size.
                $rows = $known->get($storagePath, collect());
                if ($rows->contains(fn (Document $row) => $row->mime_type === null || $row->size_bytes !== $size)) {
                    Document::query()->where('storage_path', $storagePath)->update([
                        'mime_type' => File::mimeType($source) ?: 'application/octet-stream',
                        'size_bytes' => $size,
                    ]);
                }
            } catch (Throwable $e) {
                report($e);
                $run->warn(self::AREA, "Document {$file['document']}: the file \"{$file['legacy']}\" could not be copied. {$e->getMessage()}");
            }
        }
    }
}
