<?php

declare(strict_types=1);

namespace App\Domain\Assistant;

use Illuminate\Support\Collection;

/**
 * Point 63, A140, A141: open proposals that exclude each other – one keeps a document (a duplicate's keep_id) that
 * another removes (delete, or a duplicate's remove_id), or two remove both documents of one duplicate pair. Taken over
 * together, both copies of a paper could end in the Papierkorb. Such proposals are left out of "Alle übernehmen" and
 * marked on their tiles; one at a time the person decides. Pure: only the payloads count.
 */
final class ProposalConflicts
{
    /**
     * @param  Collection<int, Proposal>  $open
     * @return array<string, true> the ids of the proposals in a conflict
     */
    public static function find(Collection $open): array
    {
        $keeps = [];
        $removes = [];
        foreach ($open as $proposal) {
            $p = $proposal->payload;
            if ($proposal->kind === Proposal::DUPLICATE) {
                $keeps[(string) ($p['keep_id'] ?? '')][] = $proposal->id;
                $removes[(string) ($p['remove_id'] ?? '')][] = $proposal->id;
            } elseif ($proposal->kind === Proposal::DELETE) {
                $removes[(string) ($p['document_id'] ?? '')][] = $proposal->id;
            }
        }
        $conflicts = [];
        foreach ($keeps as $document => $keepers) {
            $others = array_diff($removes[$document] ?? [], $keepers);
            if ($others !== []) {
                foreach ([...$keepers, ...$others] as $id) {
                    $conflicts[$id] = true;
                }
            }
        }

        return $conflicts;
    }
}
