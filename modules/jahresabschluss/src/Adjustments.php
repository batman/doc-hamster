<?php

declare(strict_types=1);

namespace DocHamsterModules\Jahresabschluss;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Point 82: what the owner adds on top of the bookings – year-end entries, assets to depreciate (A184) and bookings
 * split over several lines (A185). Also used when an assistant's proposal is taken over (point 83).
 */
final class Adjustments
{
    public function __construct(private readonly string $orgId) {}

    public function addEntry(int $year, string $text, int $amount, string $debit, string $credit): void
    {
        DB::table('m_jahresabschluss_entries')->insert([
            'id' => strtolower((string) Str::ulid()), 'org_id' => $this->orgId, 'year' => $year, 'text' => mb_substr($text, 0, 200),
            'amount_minor' => $amount, 'debit' => $debit, 'credit' => $credit, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return list<object{id: string, name: string, cost_minor: int, first_year: int, years: int}> */
    public function assets(): array
    {
        /** @var list<object{id: string, name: string, cost_minor: int, first_year: int, years: int}> */
        return DB::table('m_jahresabschluss_assets')->where('org_id', $this->orgId)->orderBy('first_year')->orderBy('name')->get()->all();
    }

    public function addAsset(string $name, int $cost, int $firstYear, int $years): void
    {
        DB::table('m_jahresabschluss_assets')->insert([
            'id' => strtolower((string) Str::ulid()), 'org_id' => $this->orgId, 'name' => mb_substr($name, 0, 120), 'cost_minor' => $cost,
            'first_year' => $firstYear, 'years' => $years, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function removeAsset(string $id): void
    {
        DB::table('m_jahresabschluss_assets')->where('org_id', $this->orgId)->where('id', $id)->delete();
    }

    /**
     * A184: the depreciation of every asset in that year, as year-end entries (Depreciation / Property, plant and equipment).
     *
     * @return list<array{amount: int, debit: string, credit: string, text: string}>
     */
    public function depreciation(int $year): array
    {
        $out = [];
        foreach ($this->assets() as $asset) {
            $amount = Depreciation::forYear((int) $asset->cost_minor, (int) $asset->first_year, (int) $asset->years, $year);
            if ($amount > 0) {
                $out[] = ['amount' => $amount, 'debit' => 'depreciation', 'credit' => 'equipment', 'text' => (string) $asset->name];
            }
        }

        return $out;
    }

    /** @return array<string, list<object{id: string, subject_id: string, line: string, amount_minor: int}>> booking id => its parts */
    public function splits(): array
    {
        $out = [];
        foreach (DB::table('m_jahresabschluss_splits')->where('org_id', $this->orgId)->orderBy('created_at')->get() as $part) {
            /** @var object{id: string, subject_id: string, line: string, amount_minor: int} $part */
            $out[(string) $part->subject_id][] = $part;
        }

        return $out;
    }

    public function addSplit(string $subjectId, string $line, int $amount): void
    {
        DB::table('m_jahresabschluss_splits')->insert([
            'id' => strtolower((string) Str::ulid()), 'org_id' => $this->orgId, 'subject_id' => $subjectId, 'line' => $line,
            'amount_minor' => $amount, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function removeSplit(string $id): void
    {
        DB::table('m_jahresabschluss_splits')->where('org_id', $this->orgId)->where('id', $id)->delete();
    }
}
