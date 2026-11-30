<?php

declare(strict_types=1);

namespace App\Domain\Assistant;

use App\Domain\Documents\Document;
use App\Domain\Documents\DocumentFile;
use App\Domain\Documents\Folder;
use App\Domain\Optimize\OriginalKeeper;
use App\Domain\Org\OrgScope;
use App\Domain\Properties\DocumentProperty;
use App\Domain\Properties\Property;
use App\Events\TextRecognized;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * A49, A50, point 56: docHamster itself notices a document that is there twice and files a duplicate proposal under Vorschläge
 * (like an assistant, nothing happens before the person's click). The same file (sha256) is sure; the same invoice
 * number with the same amount, or nearly the same text, is likely – a second scan or photo of the same paper (A56: the better picture is the
 * one proposed to stay, the links move to it). Runs after the recognition; a failure never fails it.
 */
final class DuplicateFinder
{
    public const NAME = 'docHamster';

    public function handle(TextRecognized $event): void
    {
        if (OriginalKeeper::isOriginal($event->documentId)) {
            return;
        }
        try {
            $this->check($event->documentId);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function check(string $documentId): void
    {
        $document = Document::query()->withoutGlobalScope(OrgScope::class)->whereKey($documentId)->first();
        if ($document === null) {
            return;
        }
        $org = $document->org_id;
        // A94: private folders (A69) take no part – neither the new document nor its twin.
        $private = Folder::privateBranch($org);
        if ($document->folder_id !== null && in_array($document->folder_id, $private, true)) {
            return;
        }
        $open = static fn () => Document::query()->withoutGlobalScope(OrgScope::class)->where('org_id', $org)
            ->where(static fn ($q) => $q->whereNull('folder_id')->orWhereNotIn('folder_id', $private))->select('id');
        $hashes = DocumentFile::query()->withoutGlobalScope(OrgScope::class)->where('document_id', $document->id)->pluck('sha256')->filter()->all();
        if ($hashes !== []) {
            $same = DocumentFile::query()->withoutGlobalScope(OrgScope::class)->where('org_id', $org)->whereIn('sha256', $hashes)
                ->where('document_id', '!=', $document->id)
                ->whereIn('document_id', $open())
                ->value('document_id');
            $twin = is_string($same) ? Document::query()->withoutGlobalScope(OrgScope::class)->whereKey($same)->first() : null;
            if ($twin !== null) {
                // Point 49: the same file – the one that was there first stays, whichever of the two is checked.
                [$keep, $remove] = self::older($twin, $document);
                self::propose($keep, $remove, 'same_file', true);

                return;
            }
        }
        $twin = $this->sameInvoice($document);
        if ($twin !== null && ($twin->folder_id === null || ! in_array($twin->folder_id, $private, true))) {
            [$keep, $remove] = self::quality($twin) >= self::quality($document) ? [$twin, $document] : [$document, $twin];
            self::propose($keep, $remove, 'same_invoice', false);

            return;
        }
        // Point 56: nearly the same text (a printed copy, another scan) – never sure, the person or the assistant looks.
        $twin = self::sameText($document, $open());
        if ($twin !== null) {
            [$keep, $remove] = self::older($twin, $document);
            self::propose($keep, $remove, 'same_text', false);
        }
    }

    /**
     * Files the pair once (Proposal::file finds it either way round) and never again once the person rejected it or
     * an assistant withdrew it.
     */
    public static function propose(Document $keep, Document $remove, string $why, bool $sure): void
    {
        $decided = Proposal::query()->withoutGlobalScope(OrgScope::class)->where('org_id', $keep->org_id)
            ->whereIn('fingerprint', Proposal::pairPrints($keep->id, $remove->id))->whereIn('status', ['rejected', Proposal::WITHDRAWN])->exists();
        if (! $decided) {
            Proposal::file(Proposal::DUPLICATE, ['keep_id' => $keep->id, 'remove_id' => $remove->id], (string) __('proposals.found.'.$why), self::NAME, $sure, $keep->org_id);
        }
    }

    /** @return array{Document, Document} the one that came first, then the other */
    public static function older(Document $a, Document $b): array
    {
        $first = $a->created_at->getTimestamp() <=> $b->created_at->getTimestamp();

        return $first < 0 || ($first === 0 && strcmp($a->id, $b->id) <= 0) ? [$a, $b] : [$b, $a];
    }

    /**
     * Point 56: another recognised document of the organisation with nearly the same text.
     *
     * @param  Builder<Document>  $open
     */
    private static function sameText(Document $document, $open): ?Document
    {
        $text = (string) $document->getAttribute('ocr_text');
        $mine = TextTwin::tokens($text);
        if (count($mine['words']) < TextTwin::MIN_WORDS) {
            return null;
        }
        // Only texts of a similar length are read at all.
        $length = strlen($text);
        $found = null;
        Document::query()->withoutGlobalScope(OrgScope::class)->where('org_id', $document->org_id)->whereKeyNot($document->id)
            ->whereIn('id', $open)->where('ocr_status', 'done')->whereNotNull('ocr_text')
            ->whereRaw('length(ocr_text) between ? and ?', [intdiv($length, 2), $length * 2])->select(['id', 'ocr_text'])
            ->chunkById(200, static function ($chunk) use ($mine, &$found): bool {
                foreach ($chunk as $other) {
                    if (TextTwin::same($mine, TextTwin::tokens((string) $other->getAttribute('ocr_text')))) {
                        $found = $other->id;

                        return false;
                    }
                }

                return true;
            });

        return $found === null ? null : Document::query()->withoutGlobalScope(OrgScope::class)->whereKey($found)->first();
    }

    /** Another document with the same invoice number (letters and digits only, at least 4) and the same amount. */
    private function sameInvoice(Document $document): ?Document
    {
        $keys = Property::query()->withoutGlobalScope(OrgScope::class)->where('org_id', $document->org_id)->whereIn('key', ['invoice_number', 'invoice_amount'])->pluck('id', 'key');
        if (! isset($keys['invoice_number'], $keys['invoice_amount'])) {
            return null;
        }
        $values = DocumentProperty::query()->withoutGlobalScope(OrgScope::class)->where('document_id', $document->id)->get()->keyBy('property_id');
        $number = self::compact((string) $values->get($keys['invoice_number'])?->value_text);
        $amount = $values->get($keys['invoice_amount'])?->value_int;
        if (strlen($number) < 4 || $amount === null) {
            return null;
        }
        $sameAmount = DocumentProperty::query()->withoutGlobalScope(OrgScope::class)->where('org_id', $document->org_id)
            ->where('property_id', $keys['invoice_amount'])->where('value_int', $amount)->where('document_id', '!=', $document->id)->pluck('document_id');
        if ($sameAmount->isEmpty()) {
            return null;
        }
        $candidates = DocumentProperty::query()->withoutGlobalScope(OrgScope::class)->where('property_id', $keys['invoice_number'])
            ->whereIn('document_id', $sameAmount)->get();
        foreach ($candidates as $candidate) {
            if (self::compact((string) $candidate->value_text) === $number) {
                $twin = Document::query()->withoutGlobalScope(OrgScope::class)->whereKey($candidate->document_id)->first();
                if ($twin !== null) {
                    return $twin;
                }
            }
        }

        return null;
    }

    /** A56: how good the picture is – pixels of a photo, bytes per page of a PDF (a scan with more detail is larger). */
    public static function quality(Document $document): int
    {
        $best = 0;
        foreach (DocumentFile::query()->withoutGlobalScope(OrgScope::class)->where('document_id', $document->id)->get() as $file) {
            $score = (int) $file->size;
            if (str_starts_with($file->mime, 'image/')) {
                $size = @getimagesize(Storage::disk('local')->path($file->path));
                $score = is_array($size) ? $size[0] * $size[1] : $score;
            }
            $best = max($best, $score);
        }

        return $best;
    }

    private static function compact(string $text): string
    {
        return mb_strtolower((string) preg_replace('/[^\p{L}\p{N}]+/u', '', $text));
    }
}
