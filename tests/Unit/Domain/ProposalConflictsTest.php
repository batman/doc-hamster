<?php

declare(strict_types=1);

use App\Domain\Assistant\Proposal;
use App\Domain\Assistant\ProposalConflicts;
use Illuminate\Support\Collection;

/*
| Point 63, A140: proposals that would put both copies of a paper into the Papierkorb (pure).
*/

function proposal(string $id, string $kind, array $payload): Proposal
{
    $p = new Proposal;
    $p->forceFill(['id' => $id, 'kind' => $kind, 'payload' => $payload]);

    return $p;
}

it('marks a duplicate that keeps A against a proposal that deletes A', function (): void {
    $open = new Collection([
        proposal('dup', Proposal::DUPLICATE, ['keep_id' => 'A', 'remove_id' => 'B']),
        proposal('del', Proposal::DELETE, ['document_id' => 'A']),
        proposal('other', Proposal::DELETE, ['document_id' => 'C']),
    ]);

    expect(ProposalConflicts::find($open))->toBe(['dup' => true, 'del' => true]);
});

it('marks two duplicates of one pair the other way round, and leaves a lone duplicate alone', function (): void {
    expect(ProposalConflicts::find(new Collection([
        proposal('ab', Proposal::DUPLICATE, ['keep_id' => 'A', 'remove_id' => 'B']),
        proposal('ba', Proposal::DUPLICATE, ['keep_id' => 'B', 'remove_id' => 'A']),
    ])))->toBe(['ab' => true, 'ba' => true])
        ->and(ProposalConflicts::find(new Collection([
            proposal('ab', Proposal::DUPLICATE, ['keep_id' => 'A', 'remove_id' => 'B']),
            proposal('link', Proposal::LINK, ['document_id' => 'A', 'transaction_id' => 'T']),
        ])))->toBe([]);
});
