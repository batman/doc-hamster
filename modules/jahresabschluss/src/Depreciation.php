<?php

declare(strict_types=1);

namespace DocHamsterModules\Jahresabschluss;

/**
 * Point 82 (A184): straight-line depreciation – the cost spread evenly over the useful life the advisor names, a full
 * year from the first year on; the last year takes what is left, so the sum is exactly the cost. Pure.
 */
final class Depreciation
{
    public static function forYear(int $cost, int $firstYear, int $years, int $year): int
    {
        if ($cost <= 0 || $years <= 0 || $year < $firstYear || $year >= $firstYear + $years) {
            return 0;
        }
        $each = intdiv($cost, $years);

        return $year === $firstYear + $years - 1 ? $cost - $each * ($years - 1) : $each;
    }
}
