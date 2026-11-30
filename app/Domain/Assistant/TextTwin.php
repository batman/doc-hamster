<?php

declare(strict_types=1);

namespace App\Domain\Assistant;

/**
 * Point 56: two documents with nearly the same text – a printed copy of a scanned paper, a second scan. Pure: the
 * words (letters, at least 2) and the numbers (at least 3 digits: dates, amounts, invoice and customer numbers) are
 * compared as sets. Both must overlap strongly – a monthly bill of the same sender shares its words but not its
 * numbers. Too short texts never count (a receipt with ten words is no proof).
 */
final class TextTwin
{
    /** Distinct words a text needs before it is compared at all. */
    public const MIN_WORDS = 25;

    private const WORDS = 0.8;

    private const NUMBERS = 0.8;

    /** Without numbers on either side the words alone must fit closer. */
    private const WORDS_ONLY = 0.9;

    /**
     * @return array{words: array<string, true>, numbers: array<string, true>}
     */
    public static function tokens(string $text): array
    {
        $words = [];
        $numbers = [];
        preg_match_all('/[\p{L}\p{N}]+(?:[.,\/-][\p{L}\p{N}]+)*/u', mb_strtolower($text), $found);
        foreach ($found[0] as $token) {
            $digits = (string) preg_replace('/\D+/', '', $token);
            if (strlen($digits) >= 3) {
                $numbers['#'.$digits] = true; // '#': stays a string key
            } elseif ($digits === '' && mb_strlen($token) >= 2) {
                $words[$token] = true;
            }
        }

        return ['words' => $words, 'numbers' => $numbers];
    }

    /**
     * @param  array{words: array<string, true>, numbers: array<string, true>}  $a
     * @param  array{words: array<string, true>, numbers: array<string, true>}  $b
     */
    public static function same(array $a, array $b): bool
    {
        if (count($a['words']) < self::MIN_WORDS || count($b['words']) < self::MIN_WORDS || ! self::closeInSize(count($a['words']), count($b['words']))) {
            return false;
        }
        $words = self::overlap($a['words'], $b['words']);
        if ($a['numbers'] === [] && $b['numbers'] === []) {
            return $words >= self::WORDS_ONLY;
        }

        return $words >= self::WORDS && self::overlap($a['numbers'], $b['numbers']) >= self::NUMBERS;
    }

    /** A cheap check before the sets are compared: the smaller has at least 3/4 of the larger's words. */
    public static function closeInSize(int $a, int $b): bool
    {
        return min($a, $b) * 4 >= max($a, $b) * 3;
    }

    /**
     * Jaccard: shared / all.
     *
     * @param  array<string, true>  $a
     * @param  array<string, true>  $b
     */
    private static function overlap(array $a, array $b): float
    {
        $all = count($a + $b);

        return $all === 0 ? 0.0 : count(array_intersect_key($a, $b)) / $all;
    }
}
