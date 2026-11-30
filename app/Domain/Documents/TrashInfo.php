<?php

declare(strict_types=1);

namespace App\Domain\Documents;

use App\Domain\Assistant\Proposal;
use App\Domain\Audit\AuditLogEntry;
use App\Domain\Auth\User;
use Illuminate\Support\Collection;

/**
 * Point 61: who put a document into the Papierkorb and how – read from the audit trail (document.trashed). A taken
 * over proposal names its kind and where it came from (an assistant or docHamster itself). Without an entry (a folder
 * deleted with its content, older documents) only the time is known.
 */
final class TrashInfo
{
    /**
     * @param  Collection<int, Document>  $documents
     * @return array<string, array{person: string|null, proposal: Proposal|null}>
     */
    public static function for(Collection $documents): array
    {
        if ($documents->isEmpty()) {
            return [];
        }
        $entries = AuditLogEntry::query()->where('action', 'document.trashed')->where('subject_type', 'documents')
            ->whereIn('subject_id', $documents->pluck('id')->all())->orderBy('id')->get(['user_id', 'subject_id', 'meta_json'])
            ->keyBy('subject_id');
        $people = User::query()->whereIn('id', $entries->pluck('user_id')->filter()->unique()->all())->get()->keyBy('id');
        $proposals = Proposal::query()->whereIn('id', $entries->map(static fn (AuditLogEntry $e): mixed => $e->meta_json['proposal'] ?? null)->filter()->all())->get()->keyBy('id');
        $info = [];
        foreach ($entries as $id => $entry) {
            $proposalId = $entry->meta_json['proposal'] ?? null;
            $info[(string) $id] = [
                'person' => $people->get((string) $entry->user_id)?->display_name,
                'proposal' => is_string($proposalId) ? $proposals->get($proposalId) : null,
            ];
        }

        return $info;
    }

    /**
     * The line under a document in the Papierkorb: "Gelöscht am … von … (Vorschlag „…“ von Claude)".
     *
     * @param  array{person: string|null, proposal: Proposal|null}|null  $info
     */
    public static function line(Document $document, ?array $info): string
    {
        $when = $document->deleted_at?->format('d.m.Y H:i') ?? '';
        $line = $info !== null && $info['person'] !== null
            ? __('documents.trash_info.by', ['date' => $when, 'person' => $info['person']])
            : __('documents.deleted_at', ['date' => $when]);
        $proposal = $info['proposal'] ?? null;
        if ($proposal !== null) {
            $line .= ' '.__('documents.trash_info.proposal', ['kind' => __('proposals.tile.'.$proposal->kind), 'from' => $proposal->assistant ?? __('proposals.assistant')]);
        }

        return (string) $line;
    }
}
