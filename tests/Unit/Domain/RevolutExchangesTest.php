<?php

declare(strict_types=1);

use DocHamsterModules\Revolut\Exchanges;

require_once __DIR__.'/../../../modules/revolut/src/Exchanges.php';

/*
| Point 82 (A182): an exchange EUR → USD whose two sides came in swapped is put right; a right one stays. Synthetic.
*/

it('puts a swapped exchange right', function (): void {
    $fixed = Exchanges::fix([
        ['id' => 'eur', 'account' => 'A', 'date' => '2030-06-19', 'currency' => 'EUR', 'amount' => 40000, 'orig' => 40000, 'orig_currency' => 'USD'],
        ['id' => 'usd', 'account' => 'B', 'date' => '2030-06-19', 'currency' => 'USD', 'amount' => -34849, 'orig' => -34849, 'orig_currency' => 'EUR'],
    ]);

    expect($fixed)->toBe([
        'eur' => ['amount' => -34849, 'orig' => -40000],
        'usd' => ['amount' => 40000, 'orig' => 34849],
    ]);
});

it('leaves a right exchange and a lone side alone', function (): void {
    expect(Exchanges::fix([
        ['id' => 'eur', 'account' => 'A', 'date' => '2030-06-19', 'currency' => 'EUR', 'amount' => -34849, 'orig' => -40000, 'orig_currency' => 'USD'],
        ['id' => 'usd', 'account' => 'B', 'date' => '2030-06-19', 'currency' => 'USD', 'amount' => 40000, 'orig' => 34849, 'orig_currency' => 'EUR'],
    ]))->toBe([])
        ->and(Exchanges::fix([
            ['id' => 'eur', 'account' => 'A', 'date' => '2030-06-19', 'currency' => 'EUR', 'amount' => 40000, 'orig' => 40000, 'orig_currency' => 'USD'],
        ]))->toBe([]);
});
