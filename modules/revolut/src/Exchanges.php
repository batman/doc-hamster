<?php

declare(strict_types=1);

namespace DocHamsterModules\Revolut;

use App\Domain\Banking\Transaction;

/**
 * Point 82 (A182): a currency exchange between two own accounts came in with its two sides swapped – the EUR account
 * showed +400.00 "EUR" (really the 400 USD bought) and the USD account −348.49 "USD" (really the 348.49 EUR paid). Each
 * side then carries the other side's amount as its own, with the same number as its original amount. Such a pair is put
 * right: each side takes the amount the other side names in its currency; the original follows with the opposite sign.
 */
final class Exchanges
{
    /**
     * @param  list<array{id: string, account: string, date: string, currency: string, amount: int, orig: int|null, orig_currency: string|null}>  $sides
     * @return array<string, array{amount: int, orig: int}> booking id => the right amount and original
     */
    public static function fix(array $sides): array
    {
        $wrong = array_values(array_filter($sides, static fn (array $s): bool => $s['orig'] !== null && $s['orig_currency'] !== null
            && $s['orig_currency'] !== $s['currency'] && abs($s['orig']) === abs($s['amount']) && $s['amount'] !== 0));
        $fixed = [];
        foreach ($wrong as $a) {
            foreach ($wrong as $b) {
                if ($a['id'] === $b['id'] || $a['account'] === $b['account'] || $a['date'] !== $b['date'] || isset($fixed[$a['id']]) || isset($fixed[$b['id']])
                    || $a['orig_currency'] !== $b['currency'] || $b['orig_currency'] !== $a['currency'] || ($a['amount'] < 0) === ($b['amount'] < 0)) {
                    continue;
                }
                // a's real amount is the one b names in a's currency, with b's sign (b's sign is a's real one).
                $aAmount = $b['orig'];
                $bAmount = $a['orig'];
                $fixed[$a['id']] = ['amount' => (int) $aAmount, 'orig' => -(int) $bAmount];
                $fixed[$b['id']] = ['amount' => (int) $bAmount, 'orig' => -(int) $aAmount];
            }
        }

        return $fixed;
    }

    /** Puts every such pair of the organisation right; returns how many bookings changed. */
    public static function repair(): int
    {
        $rows = Transaction::query()->where('kind', 'EXCHANGE')->whereNotNull('orig_amount_minor')->limit(2000)->get();
        $sides = $rows->map(static fn (Transaction $t): array => ['id' => (string) $t->id, 'account' => (string) $t->bank_account_id,
            'date' => $t->booking_date->format('Y-m-d'), 'currency' => (string) $t->currency, 'amount' => (int) $t->amount_minor,
            'orig' => $t->orig_amount_minor === null ? null : (int) $t->orig_amount_minor, 'orig_currency' => $t->orig_currency])->values()->all();
        $fixed = self::fix(array_values($sides));
        foreach ($fixed as $id => $values) {
            Transaction::query()->whereKey($id)->update(['amount_minor' => $values['amount'], 'orig_amount_minor' => $values['orig']]);
        }

        return count($fixed);
    }
}
