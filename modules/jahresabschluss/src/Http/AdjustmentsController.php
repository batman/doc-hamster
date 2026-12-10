<?php

declare(strict_types=1);

namespace DocHamsterModules\Jahresabschluss\Http;

use App\Domain\Org\CurrentOrg;
use App\Domain\Properties\PropertyValues;
use App\Modules\ModuleRuntime;
use DocHamsterModules\Jahresabschluss\Adjustments;
use DocHamsterModules\Jahresabschluss\Lines;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Point 82: assets with their useful life (A184 – the module books the depreciation every year) and bookings split
 * over several lines (A185, e.g. rent and deposit in one transfer). Only the owner, like the rest of the settings.
 */
final class AdjustmentsController
{
    public function asset(Request $request, CurrentOrg $org): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2100'],
            'name' => ['required', 'string', 'max:120'],
            'cost' => ['required', 'string', 'max:30'],
            'first_year' => ['required', 'integer', 'between:2000,2100'],
            'years' => ['required', 'integer', 'between:1,100'],
        ]);
        $cost = self::minor((string) $data['cost']);
        if ($cost === null || $cost <= 0) {
            return back()->withErrors(['cost' => __('m-jahresabschluss::texts.amount_invalid')])->withInput();
        }
        self::adjust($org)->addAsset((string) $data['name'], $cost, (int) $data['first_year'], (int) $data['years']);

        return self::back((int) $data['year'], 'saved');
    }

    public function removeAsset(Request $request, string $id, CurrentOrg $org): RedirectResponse
    {
        self::adjust($org)->removeAsset($id);

        return self::back($request->integer('year', (int) now()->format('Y') - 1), 'removed');
    }

    public function split(Request $request, CurrentOrg $org): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2100'],
            'subject_id' => ['required', 'string', 'size:26'],
            'line' => ['required', Rule::in(Lines::BOOKABLE)],
            'amount' => ['required', 'string', 'max:30'],
        ]);
        $adjust = self::adjust($org);
        $id = strtolower((string) $data['subject_id']);
        $booking = ModuleRuntime::context('jahresabschluss')->bookings()->whereKey($id)->first();
        $amount = self::minor((string) $data['amount']);
        $taken = array_sum(array_map(static fn (object $p): int => (int) $p->amount_minor, $adjust->splits()[$id] ?? []));
        if ($booking === null || $amount === null || $amount <= 0 || $taken + $amount > abs((int) $booking->getAttribute('amount_minor'))) {
            return back()->withErrors(['amount' => __('m-jahresabschluss::texts.split_invalid')])->withInput();
        }
        $adjust->addSplit($id, (string) $data['line'], $amount);

        return self::back((int) $data['year'], 'saved');
    }

    public function removeSplit(Request $request, string $id, CurrentOrg $org): RedirectResponse
    {
        self::adjust($org)->removeSplit($id);

        return self::back($request->integer('year', (int) now()->format('Y') - 1), 'removed');
    }

    private static function adjust(CurrentOrg $org): Adjustments
    {
        abort_unless(Gate::allows('modules.manage'), 403);

        return new Adjustments($org->id());
    }

    private static function back(int $year, string $message): RedirectResponse
    {
        return redirect()->route('m.jahresabschluss.settings', ['year' => max(2000, min(2100, $year))])->with('status', __('m-jahresabschluss::texts.'.$message));
    }

    private static function minor(string $raw): ?int
    {
        $parsed = trim($raw) === '' ? null : PropertyValues::parseAmount($raw);

        return $parsed === null ? null : $parsed[0];
    }
}
