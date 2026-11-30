<?php

declare(strict_types=1);

namespace App\Jobs\Local;

use App\Domain\Assistant\DuplicateFinder;
use App\Domain\Assistant\TextTwin;
use App\Domain\Documents\Document;
use App\Domain\Documents\Folder;
use App\Domain\Log\LogEntry;
use App\Queue\QueueName;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * A137: once after the update, every recognised document is compared with the others of its organisation by its text
 * (point 56) – the copies that came in before the check existed. Each pair is filed once as an unsure duplicate
 * proposal (the older stays); a pair already rejected or withdrawn is left alone. Dispatched by the migration; the
 * cron worker runs it. One Logbuch entry per organisation with the count.
 */
final class FindTextTwins implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct()
    {
        $this->onQueue(QueueName::LocalLow->value);
    }

    /** @return array<string, int> pairs found per organisation */
    public function handle(): array
    {
        $counts = [];
        foreach (Document::query()->withoutGlobalScopes()->whereNull('deleted_at')->distinct()->pluck('org_id') as $org) {
            $private = Folder::privateBranch((string) $org);
            $tokens = [];
            Document::query()->withoutGlobalScopes()->where('org_id', $org)->whereNull('deleted_at')->where('ocr_status', 'done')->whereNotNull('ocr_text')
                ->where(static fn ($q) => $q->whereNull('folder_id')->orWhereNotIn('folder_id', $private))
                ->select(['id', 'ocr_text'])->lazyById(200)->each(static function (Document $document) use (&$tokens): void {
                    $t = TextTwin::tokens((string) $document->getAttribute('ocr_text'));
                    if (count($t['words']) >= TextTwin::MIN_WORDS) {
                        $tokens[$document->id] = $t;
                    }
                });
            // Fewest words first: a pair is only compared while their sizes stay close.
            uasort($tokens, static fn (array $a, array $b): int => count($a['words']) <=> count($b['words']));
            $ids = array_keys($tokens);
            $paired = [];
            foreach ($ids as $i => $a) {
                for ($j = $i + 1, $n = count($ids); $j < $n; $j++) {
                    $b = $ids[$j];
                    if (! TextTwin::closeInSize(count($tokens[$a]['words']), count($tokens[$b]['words']))) {
                        break;
                    }
                    if (isset($paired[$a]) || isset($paired[$b]) || ! TextTwin::same($tokens[$a], $tokens[$b])) {
                        continue;
                    }
                    $docs = Document::query()->withoutGlobalScopes()->whereKey([$a, $b])->get()->keyBy('id');
                    $first = $docs->get($a);
                    $second = $docs->get($b);
                    if ($first !== null && $second !== null) {
                        [$keep, $remove] = DuplicateFinder::older($first, $second);
                        DuplicateFinder::propose($keep, $remove, 'same_text', false);
                        $paired[$a] = $paired[$b] = true;
                        $counts[(string) $org] = ($counts[(string) $org] ?? 0) + 1;
                    }
                }
            }
        }
        foreach ($counts as $orgId => $count) {
            LogEntry::write('general', 'event', trans_choice('proposals.found.text_twins', $count, ['count' => $count]), 'document.text_twins', $orgId);
        }

        return $counts;
    }
}
