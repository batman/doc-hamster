<?php

declare(strict_types=1);

namespace App\Domain\Documents;

use App\Domain\Optimize\OptimizeQueue;
use App\Domain\Org\Organization;
use App\Jobs\Local\RecognizeText;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Takes in one file: checked by its bytes, stored outside the web root
 * (PLAN §11.2), with its small preview. Used by the upload and the printer.
 */
final class DocumentIntake
{
    private const EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/heic' => 'heic',
        'application/pdf' => 'pdf',
    ];

    /**
     * From the file's bytes – client name and client MIME type can say anything.
     *
     * @return array{string, string}|null MIME type and file extension, null for anything else
     */
    public static function detect(mixed $upload): ?array
    {
        if (! $upload instanceof UploadedFile) {
            return null;
        }
        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($upload->getRealPath());

        return isset(self::EXTENSIONS[$mime]) ? [$mime, self::EXTENSIONS[$mime]] : null;
    }

    /**
     * Without a folder the document waits in the Posteingang until it is filed (A358).
     *
     * @param  list<string>  $tagIds
     */
    public static function store(UploadedFile $upload, string $mime, string $extension, string $orgId, string $userId, string $title, array $tagIds = [], bool $inPrintTray = false, ?string $folderId = null, ?string $source = null): Document
    {
        $document = DB::transaction(static function () use ($upload, $mime, $extension, $orgId, $userId, $title, $tagIds, $inPrintTray, $folderId, $source): Document {
            $document = Document::query()->create([
                'org_id' => $orgId,
                'folder_id' => $folderId,
                'uploaded_by' => $userId,
                'title' => Str::limit(self::readableTitle($title), 250, ''),
                'in_print_tray' => $inPrintTray,
                'source' => $source,
                // Point 55: the file's own name as it came (upload, printer job, mail attachment, assistant).
                'original_name' => Str::limit($upload->getClientOriginalName(), 250, '') ?: null,
            ]);
            $path = $upload->storeAs($orgId.'/'.now()->format('Y/m'), Str::lower((string) Str::ulid()).'.'.$extension, 'local');

            DocumentFile::query()->create([
                'org_id' => $orgId,
                'document_id' => $document->id,
                'path' => (string) $path,
                'mime' => $mime,
                'size' => (int) $upload->getSize(),
                'sha256' => (string) hash_file('sha256', $upload->getRealPath()),
            ]);
            $document->tags()->sync($tagIds);

            return $document;
        });

        // Once, at upload: lists show only this small copy (design point 14).
        $file = $document->files()->firstOrFail();
        $file->update(['thumb_path' => Thumbnail::make($file)]);
        // Point 214: until the text names a date, the photo's or PDF's own date (else the upload day).
        app(ReceiptDate::class)->sync($document);

        // Text for the search, in the background (cron worker, local queue). Point 236: with "Dokumentgröße
        // optimieren" on, a big file is optimised first and the recognition reads the smaller one.
        $document->forceFill(['ocr_status' => 'pending'])->save();
        $organization = Organization::query()->find($orgId);
        if ($organization === null || ! OptimizeQueue::first($file, $organization)) {
            RecognizeText::dispatch($document->id);
        }

        return $document;
    }

    /**
     * Point 59, A138: a full path (a print job named "C:\Users\…\Brief.pdf", "/home/…/scan.jpg") becomes its file name;
     * every other title stays as it is.
     */
    public static function readableTitle(string $title): string
    {
        $title = trim($title);
        if (preg_match('~^(?:[A-Za-z]:[\\\\/]|\\\\|/|file:/)~', $title) !== 1) {
            return $title;
        }
        $name = trim((string) preg_replace('~^.*[\\\\/]~', '', $title));

        return $name !== '' ? $name : $title;
    }

    /** Point 45/48: a document with this file (SHA-256 of its bytes) – one that is there wins over one in the Papierkorb; one being deleted for good counts as gone. */
    public static function known(string $sha): ?Document
    {
        $ids = DocumentFile::query()->where('sha256', $sha)->pluck('document_id')->all();
        if ($ids === []) {
            return null;
        }

        return Document::query()->withTrashed()->whereIn('id', $ids)->whereNull('purge_after')
            ->orderByRaw('case when deleted_at is null then 0 else 1 end')->first();
    }
}
