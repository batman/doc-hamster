{{-- Einstellungen → Module → Jahresabschluss (point 74): checks and preview on top, then the open points, then what
     decides the figures. Only building blocks of the styleguide; every field saves at once and draws the page again. --}}
@extends('layouts.settings')

@section('title', __('m-jahresabschluss::texts.title', ['year' => $year]))

@php
    $r = $data['result'];
    $cur = $data['currency'];
    $money = static fn (int $minor): string => \DocHamsterModules\Jahresabschluss\Report::amount($minor);
    $lineName = static fn (string $line): string => __('m-jahresabschluss::texts.lines.'.$line);
    $bookable = \DocHamsterModules\Jahresabschluss\Lines::BOOKABLE;
    $openCount = $r['checks']['unassigned'];
    $unclear = $r['checks']['unclear'];
@endphp

@section('page')
    @if (session('status'))
        <div class="toast" role="status" data-toast><x-icon name="circle-check" /><span>{{ session('status') }}</span></div>
    @endif
    @if ($errors->any())
        <p class="error" role="alert">{{ $errors->first() }}</p>
    @endif

    <section class="card">
        <h2 class="card-head"><x-icon name="calculator" />{{ __('m-jahresabschluss::texts.title', ['year' => $year]) }}
            <a class="control-button" href="{{ route('m.jahresabschluss.settings', ['year' => $year - 1]) }}" aria-label="{{ __('m-jahresabschluss::texts.prev_year') }}" data-tooltip="{{ __('m-jahresabschluss::texts.prev_year') }}"><x-icon name="chevron-left" /></a>
            <a class="control-button" href="{{ route('m.jahresabschluss.settings', ['year' => $year + 1]) }}" aria-label="{{ __('m-jahresabschluss::texts.next_year') }}" data-tooltip="{{ __('m-jahresabschluss::texts.next_year') }}"><x-icon name="chevron-right" /></a>
        </h2>
        <p class="card-text">{{ __('m-jahresabschluss::texts.intro') }}</p>
        <div class="actions">
            <a class="button" href="{{ route('m.jahresabschluss.pdf', ['year' => $year]) }}"><x-icon name="file-type-pdf" />{{ __('m-jahresabschluss::texts.pdf') }}</a>
            <a class="button button-quiet" href="{{ route('m.jahresabschluss.csv', ['year' => $year]) }}"><x-icon name="download" />{{ __('m-jahresabschluss::texts.csv') }}</a>
        </div>
        <h3>{{ __('m-jahresabschluss::texts.checks') }}</h3>
        <ul class="figure-list">
            @foreach (['opening', 'balance', 'transfers', 'cash', 'unassigned', 'unclear'] as $check)
                @php($value = $r['checks'][$check])
                <li class="figure-row">
                    <span class="figure-name">{{ __('m-jahresabschluss::texts.check.'.$check) }}</span>
                    <span>
                        @if ($value === 0)
                            <span class="pill pill-ok">OK</span>
                        @elseif (in_array($check, ['unassigned', 'unclear', 'cash'], true))
                            <span class="pill pill-warning">{{ __('m-jahresabschluss::texts.open', ['count' => $value]) }}</span>
                        @else
                            <span class="pill pill-warning">{{ __('m-jahresabschluss::texts.difference', ['amount' => $money($value).' '.$cur]) }}</span>
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>
        @if ($r['tax_due'] > 0)
            <p class="card-text">{{ __('m-jahresabschluss::texts.tax_due', ['amount' => $money($r['tax_due']).' '.$cur]) }}</p>
        @endif
        @if ($data['foreign'] !== [])
            <p class="notice">{{ __('m-jahresabschluss::texts.foreign', ['count' => count($data['foreign'])]) }}</p>
        @endif
    </section>

    <x-fold-card fold="m-jahresabschluss.preview" :title="__('m-jahresabschluss::texts.preview')" icon="eye">
        <h3>{{ __('m-jahresabschluss::texts.pl') }}</h3>
        <ul class="figure-list">
            @foreach ($r['pl'] as $line => $value)
                @continue($line === 'tax_expense')
                <li class="figure-row"><span class="figure-name">{{ \DocHamsterModules\Jahresabschluss\Lines::english($line) }}</span><span class="row-amount">{{ $money($value) }}</span></li>
            @endforeach
            <li class="figure-row is-total"><span class="figure-name">{{ __('m-jahresabschluss::texts.before_tax') }}</span><span class="row-amount">{{ $money($r['before_tax']) }}</span></li>
            <li class="figure-row"><span class="figure-name">{{ $r['tax_estimated'] > 0 ? __('m-jahresabschluss::texts.tax_estimate') : 'Tax' }}</span><span class="row-amount">{{ $money(-$r['tax']) }}</span></li>
            <li class="figure-row is-total"><span class="figure-name">{{ __('m-jahresabschluss::texts.profit') }}</span><span class="row-amount">{{ $money($r['profit']) }}</span></li>
        </ul>
        <h3>{{ __('m-jahresabschluss::texts.position') }}{{ $year }}</h3>
        <ul class="figure-list">
            @foreach ($r['assets'] as $line => $value)
                @continue($value === 0)
                <li class="figure-row"><span class="figure-name">{{ \DocHamsterModules\Jahresabschluss\Lines::english($line) }}</span><span class="row-amount">{{ $money($value) }}</span></li>
            @endforeach
            <li class="figure-row is-total"><span class="figure-name">{{ __('m-jahresabschluss::texts.total_assets') }}</span><span class="row-amount">{{ $money($r['total_assets']) }}</span></li>
            <li class="figure-row"><span class="figure-name">Share capital</span><span class="row-amount">{{ $money($r['share_capital']) }}</span></li>
            <li class="figure-row"><span class="figure-name">{{ __('m-jahresabschluss::texts.retained') }}</span><span class="row-amount">{{ $money($r['equity_changes']['closing']) }}</span></li>
            <li class="figure-row is-total"><span class="figure-name">{{ __('m-jahresabschluss::texts.total_equity') }}</span><span class="row-amount">{{ $money($r['total_equity']) }}</span></li>
            @foreach ($r['liabilities'] as $line => $value)
                @continue($value === 0)
                <li class="figure-row"><span class="figure-name">{{ \DocHamsterModules\Jahresabschluss\Lines::english($line) }}</span><span class="row-amount">{{ $money($value) }}</span></li>
            @endforeach
            <li class="figure-row is-total"><span class="figure-name">{{ __('m-jahresabschluss::texts.total_liabilities') }}</span><span class="row-amount">{{ $money($r['total_liabilities']) }}</span></li>
        </ul>
    </x-fold-card>

    <x-fold-card fold="m-jahresabschluss.unassigned" :title="__('m-jahresabschluss::texts.unassigned')" icon="alert-triangle" folded
        :summary="$openCount > 0 ? __('m-jahresabschluss::texts.open', ['count' => $openCount]) : ''" :summary-tone="$openCount > 0 ? 'warning' : null">
        <p class="card-text">{{ __('m-jahresabschluss::texts.unassigned_text') }}</p>
        @php($open = array_filter($data['rows'], static fn (array $row): bool => $row['line'] === null))
        @if ($open === [])
            <p class="card-text muted">{{ __('m-jahresabschluss::texts.none_open') }}</p>
        @else
            <ul class="figure-list">
                @foreach ($open as $row)
                    @php($b = $row['booking'])
                    <li class="figure-row">
                        <span class="figure-name">{{ $b->booking_date->format('d.m.Y') }} · {{ $b->counterparty ?? $b->purpose ?? '–' }} · {{ $b->formattedAmount() }}</span>
                        <span>
                            <form method="post" action="{{ route('m.jahresabschluss.choose') }}" data-autosave>
                                @csrf
                                <input type="hidden" name="subject_id" value="{{ $b->id }}">
                                <select name="line" aria-label="{{ __('m-jahresabschluss::texts.choose') }}">
                                    <option value="">{{ __('m-jahresabschluss::texts.choose') }}</option>
                                    @foreach ($bookable as $line)
                                        <option value="{{ $line }}">{{ $lineName($line) }}</option>
                                    @endforeach
                                </select>
                            </form>
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-fold-card>

    <x-fold-card fold="m-jahresabschluss.private" :title="__('m-jahresabschluss::texts.private')" icon="receipt" folded
        :summary="$unclear > 0 ? __('m-jahresabschluss::texts.open', ['count' => $unclear]) : ''" :summary-tone="$unclear > 0 ? 'warning' : null">
        <p class="card-text">{{ __('m-jahresabschluss::texts.private_text') }}</p>
        @if ($data['receipts'] === [])
            <p class="card-text muted">{{ __('m-jahresabschluss::texts.none_open') }}</p>
        @else
            <ul class="figure-list">
                @foreach ($data['receipts'] as $row)
                    @php($d = $row['document'])
                    <li class="figure-row">
                        <span class="figure-name"><a href="{{ route('documents.show', $d->id) }}">{{ $d->doc_date?->format('d.m.Y') }} · {{ $d->title }}</a> · {{ $row['amount'] === null ? __('m-jahresabschluss::texts.no_amount') : $money($row['amount']).' '.$cur }}</span>
                        <span>
                            <form method="post" action="{{ route('m.jahresabschluss.choose') }}" data-autosave>
                                @csrf
                                <input type="hidden" name="subject_id" value="{{ $d->id }}">
                                <select name="line" aria-label="{{ __('m-jahresabschluss::texts.choose') }}">
                                    <option value="">{{ __('m-jahresabschluss::texts.choose') }}</option>
                                    @foreach ($bookable as $line)
                                        <option value="{{ $line }}" @selected($row['line'] === $line)>{{ $lineName($line) }}</option>
                                    @endforeach
                                    <option value="{{ \DocHamsterModules\Jahresabschluss\Books::NONE }}">{{ __('m-jahresabschluss::texts.not_company') }}</option>
                                </select>
                            </form>
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-fold-card>

    <x-fold-card fold="m-jahresabschluss.rules" :title="__('m-jahresabschluss::texts.rules')" icon="tags" folded>
        <p class="card-text">{{ __('m-jahresabschluss::texts.rules_text') }}</p>
        @foreach (['reason' => $reasons, 'tag' => $tags] as $kind => $sources)
            @continue($sources === [])
            <h3>{{ __('m-jahresabschluss::texts.'.($kind === 'tag' ? 'tags' : 'reasons')) }}</h3>
            <ul class="figure-list">
                @foreach ($sources as $id => $name)
                    <li class="figure-row">
                        <span class="figure-name">{{ $name }}</span>
                        <span>
                            <form method="post" action="{{ route('m.jahresabschluss.rule') }}" data-autosave>
                                @csrf
                                <input type="hidden" name="kind" value="{{ $kind }}">
                                <input type="hidden" name="source_id" value="{{ $id }}">
                                <select name="line" aria-label="{{ $name }}">
                                    <option value="">–</option>
                                    @foreach ($bookable as $line)
                                        <option value="{{ $line }}" @selected(($rules[$kind.':'.$id] ?? null) === $line)>{{ $lineName($line) }}</option>
                                    @endforeach
                                    @if ($kind === 'tag')
                                        <option value="{{ \DocHamsterModules\Jahresabschluss\Books::NONE }}" @selected(($rules[$kind.':'.$id] ?? null) === 'none')>{{ __('m-jahresabschluss::texts.not_company') }}</option>
                                    @endif
                                </select>
                            </form>
                        </span>
                    </li>
                @endforeach
            </ul>
        @endforeach
    </x-fold-card>

    <x-fold-card fold="m-jahresabschluss.opening" :title="__('m-jahresabschluss::texts.opening', ['year' => $year])" icon="calendar" folded>
        <p class="card-text">{{ __('m-jahresabschluss::texts.opening_text') }}</p>
        <ul class="figure-list">
            @foreach ([...array_map(static fn ($a): array => ['cash:'.$a->id, __('m-jahresabschluss::texts.cash_of', ['name' => $a->name])], $data['accounts']->all()), ...array_map(static fn (string $l): array => [$l, $lineName($l)], \DocHamsterModules\Jahresabschluss\Lines::OPENING)] as [$key, $label])
                <li class="figure-row">
                    <span class="figure-name">{{ $label }}</span>
                    <span>
                        <form method="post" action="{{ route('m.jahresabschluss.opening') }}" data-autosave>
                            @csrf
                            <input type="hidden" name="year" value="{{ $year }}">
                            <input type="hidden" name="line" value="{{ $key }}">
                            <input type="text" name="amount" inputmode="decimal" aria-label="{{ $label }}" value="{{ isset($openings[$key]) ? number_format($openings[$key] / 100, 2, ',', '.') : '' }}" placeholder="0,00">
                        </form>
                    </span>
                </li>
            @endforeach
        </ul>
    </x-fold-card>

    <x-fold-card fold="m-jahresabschluss.entries" :title="__('m-jahresabschluss::texts.entries')" icon="pencil" folded :summary="(string) count($entries)">
        <p class="card-text">{{ __('m-jahresabschluss::texts.entries_text') }}</p>
        @if ($entries !== [])
            <ul class="figure-list">
                @foreach ($entries as $entry)
                    <li class="figure-row">
                        <span class="figure-name">{{ $entry->text }}</span>
                        <span>{{ $money((int) $entry->amount_minor) }} {{ $cur }} · {{ $lineName($entry->debit) }} / {{ $lineName($entry->credit) }}
                            <form method="post" action="{{ route('m.jahresabschluss.entry.delete', $entry->id) }}" class="row-actions">
                                @csrf
                                <button type="submit" class="control-button" aria-label="{{ __('m-jahresabschluss::texts.remove') }}" data-tooltip="{{ __('m-jahresabschluss::texts.remove') }}"><x-icon name="x" /></button>
                            </form>
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
        <form method="post" action="{{ route('m.jahresabschluss.entry') }}">
            @csrf
            <input type="hidden" name="year" value="{{ $year }}">
            <div class="field"><label for="ja-text">{{ __('m-jahresabschluss::texts.entry_text') }}</label><input id="ja-text" type="text" name="text" maxlength="200" required value="{{ old('text') }}"></div>
            <div class="field"><label for="ja-amount">{{ __('m-jahresabschluss::texts.amount') }}</label><input id="ja-amount" type="text" name="amount" inputmode="decimal" required placeholder="0,00" value="{{ old('amount') }}"></div>
            @foreach (['debit', 'credit'] as $side)
                <div class="field"><label for="ja-{{ $side }}">{{ __('m-jahresabschluss::texts.'.$side) }}</label>
                    <select id="ja-{{ $side }}" name="{{ $side }}" required>
                        @foreach (\DocHamsterModules\Jahresabschluss\Lines::ENTRY as $line)
                            <option value="{{ $line }}" @selected(old($side) === $line)>{{ $lineName($line) }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
            <button type="submit"><x-icon name="plus" />{{ __('m-jahresabschluss::texts.add_entry') }}</button>
        </form>
    </x-fold-card>

    <x-fold-card fold="m-jahresabschluss.tax" :title="__('m-jahresabschluss::texts.tax')" icon="percentage" folded
        :summary="number_format($settings['rate_bp'] / 100, 2, ',', '.').' % · '.$settings['currency']">
        <p class="card-text">{{ __('m-jahresabschluss::texts.rate_text') }}</p>
        <form method="post" action="{{ route('m.jahresabschluss.rate') }}" data-autosave>
            @csrf
            <div class="field"><label for="ja-rate">{{ __('m-jahresabschluss::texts.rate') }}</label><input id="ja-rate" type="text" name="rate" inputmode="decimal" value="{{ number_format($settings['rate_bp'] / 100, 2, ',', '') }}"></div>
            <div class="field"><label for="ja-currency">{{ __('m-jahresabschluss::texts.currency') }}</label><input id="ja-currency" type="text" name="currency" maxlength="3" value="{{ $settings['currency'] }}"></div>
        </form>
    </x-fold-card>
@endsection
