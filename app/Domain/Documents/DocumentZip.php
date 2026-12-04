<?php

declare(strict_types=1);

namespace App\Domain\Documents;

use App\Domain\Backup\Zip\StreamZip;
use Illuminate\Support\Facades\Storage;

/**
 * Point 237: documents as one ZIP – the download (streamed to the browser) and, point 65, the attachment of an e-mail
 * (written to a temporary file). Files are named after the document title, a repeated name gets " (2)" (A411); the
 * caller says in which folder of the ZIP a document lies.
 */
final class DocumentZip
{
    /**
     * @param  iterable<Document>  $documents  with their files loaded
     * @param  callable(Document): string  $dirOf  the folder inside the ZIP ("Root/Sub/" or "")
     * @return list<array{string, string}> entry name => storage path
     */
    public static function entries(iterable $documents, callable $dirOf): array
    {
        $entries = [];
        $taken = [];
        foreach ($documents as $document) {
            $files = $document->files->values();
            foreach ($files as $n => $file) {
                $title = $files->count() > 1 ? $document->title.' – '.($n + 1) : $document->title;
                $entries[] = [self::unique($dirOf($document).self::safe($file->downloadName($title)), $taken), $file->path];
            }
        }

        return $entries;
    }

    /**
     * @param  resource  $out
     * @param  list<array{string, string}>  $entries
     */
    public static function write($out, array $entries): void
    {
        $zip = new StreamZip($out);
        $disk = Storage::disk('local');
        foreach ($entries as [$entry, $path]) {
            if ($disk->exists($path)) {
                $zip->addFile($entry, $disk->path($path));
            }
        }
        $zip->finish();
    }

    /** No slashes, control characters or leading dots in a name inside the ZIP (or of a file sent by e-mail). */
    public static function safe(string $name): string
    {
        $name = trim((string) preg_replace('/[\/\\\\:*?"<>|\x00-\x1F\x7F]+/u', '-', $name));
        $name = ltrim($name, '.');

        return $name === '' ? '_' : $name;
    }

    /**
     * @param  array<string, true>  $taken
     */
    private static function unique(string $entry, array &$taken): string
    {
        $dot = strrpos($entry, '.');
        $slash = strrpos($entry, '/');
        [$stem, $ext] = $dot !== false && ($slash === false || $dot > $slash) ? [substr($entry, 0, $dot), substr($entry, $dot)] : [$entry, ''];
        $candidate = $entry;
        for ($i = 2; isset($taken[mb_strtolower($candidate)]); $i++) {
            $candidate = $stem.' ('.$i.')'.$ext;
        }
        $taken[mb_strtolower($candidate)] = true;

        return $candidate;
    }
}
