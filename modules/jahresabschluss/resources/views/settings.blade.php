{{-- Einstellungen → Module → Jahresabschluss (points 74, 78): checks and preview on top, then what was put on a line by
     itself (to look through), the receipts paid privately, the lines of Gründe and tags, the opening balances, the
     year-end entries and the tax rate. Styleguide blocks only; every field saves at once and draws the page again. --}}
@extends('layouts.settings')

@section('title', __('m-jahresabschluss::texts.title', ['year' => $year]))

@php
    $lineName = static fn (string $line): string => __('m-jahresabschluss::texts.lines.'.$line);
    $bookable = \DocHamsterModules\Jahresabschluss\Lines::BOOKABLE;
    $none = \DocHamsterModules\Jahresabschluss\Books::NONE;
    $amount = static fn (int $minor): string => \DocHamsterModules\Jahresabschluss\Report::amount($minor);
    $autoRows = array_values(array_filter($data['rows'], static fn (array $row): bool => $row['auto']));
    // Big incomings first – capital and loans most likely sit there (A169).
    // A181: the asked ones (no line yet) on top, then big incomings first – capital and loans most likely sit there (A169).
    usort($autoRows, static fn (array $a, array $b): int => [$b['line'] === null, $b['booking']->amount_minor > 0, abs($b['booking']->amount_minor)] <=> [$a['line'] === null, $a['booking']->amount_minor > 0, abs($a['booking']->amount_minor)]);
    $unclear = $data['result']['checks']['unclear'];
    $rate = $data['rate_bp'];
@endphp

@section('page')
    @if (session('status'))
        <div class="toast" role="status" data-toast><x-icon name="circle-check" /><span>{{ session('status') }}</span></div>
    @endif
    @if ($errors->any())
        <p class="error" role="alert">{{ $errors->first() }}</p>
    @endif

    @include('m-jahresabschluss::_overview')

    <x-fold-card fold="m-jahresabschluss.auto" :title="__('m-jahresabschluss::texts.auto')" icon="alert-triangle" folded
        :summary="$autoRows !== [] ? __('m-jahresabschluss::texts.open', ['count' => count($autoRows)]) : ''" :summary-tone="$autoRows !== [] ? 'warning' : null">
        <p class="card-text">{{ __('m-jahresabschluss::texts.auto_text') }}</p>
        @if ($autoRows === [])
            <p class="card-text muted">{{ __('m-jahresabschluss::texts.none_open') }}</p>
        @else
            <ul class="figure-list">
                @foreach ($autoRows as $row)
                    @php($b = $row['booking'])
                    <li class="figure-row">
                        <span class="figure-name">{{ $b->booking_date->format('d.m.Y') }} · {{ $b->counterparty ?? $b->purpose ?? '–' }} · <span @class(['row-amount', 'is-income' => $b->amount_minor > 0])>{{ $b->signedAmount() }}</span>
                            @if ($row['line'] === null)<small class="error">{{ __('m-jahresabschluss::texts.ask_note') }}</small>@endif</span>
                        @if ($row['line'] !== null)
                            @include('m-jahresabschluss::_mark', ['id' => $b->id, 'line' => $row['line'], 'on' => $row['nd']])
                        @endif
                        <form method="post" action="{{ route('m.jahresabschluss.choose') }}" data-autosave>
                            @csrf
                            <input type="hidden" name="subject_id" value="{{ $b->id }}">
                            <select name="line" aria-label="{{ __('m-jahresabschluss::texts.choose') }}">
                                @if ($row['line'] === null)
                                    <option value="" selected disabled>{{ __('m-jahresabschluss::texts.ask') }}</option>
                                @endif
                                @foreach ($bookable as $line)
                                    <option value="{{ $line }}" @selected($row['line'] === $line)>{{ $lineName($line) }}</option>
                                @endforeach
                            </select>
                        </form>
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
                        <span class="figure-name"><a href="{{ route('documents.show', $d->id) }}">{{ $d->doc_date?->format('d.m.Y') }} · {{ $d->title }}</a> · {{ $row['amount'] === null ? __('m-jahresabschluss::texts.no_amount') : $amount($row['amount']).' '.$data['currency'] }}</span>
                        @if ($row['line'] !== null)
                            @include('m-jahresabschluss::_mark', ['id' => $d->id, 'line' => $row['line'], 'on' => $row['nd']])
                        @endif
                        <form method="post" action="{{ route('m.jahresabschluss.choose') }}" data-autosave>
                            @csrf
                            <input type="hidden" name="subject_id" value="{{ $d->id }}">
                            <select name="line" aria-label="{{ __('m-jahresabschluss::texts.choose') }}">
                                @foreach ($bookable as $line)
                                    <option value="{{ $line }}" @selected($row['line'] === $line)>{{ $lineName($line) }}</option>
                                @endforeach
                                <option value="{{ $none }}">{{ __('m-jahresabschluss::texts.not_company') }}</option>
                            </select>
                        </form>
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
                    @php($current = $rules[$kind.':'.$id] ?? null)
                    <li class="figure-row">
                        <span class="figure-name">{{ $name }}</span>
                        @if ($current !== null && $current !== $none)
                            @include('m-jahresabschluss::_mark', ['id' => $id, 'kind' => $kind, 'line' => $current, 'on' => isset($marked[$kind.':'.$id])])
                        @endif
                        <form method="post" action="{{ route('m.jahresabschluss.rule') }}" data-autosave>
                            @csrf
                            <input type="hidden" name="kind" value="{{ $kind }}">
                            <input type="hidden" name="source_id" value="{{ $id }}">
                            <select name="line" aria-label="{{ $name }}">
                                <option value="">{{ __('m-jahresabschluss::texts.by_itself') }}</option>
                                @foreach ($bookable as $line)
                                    <option value="{{ $line }}" @selected($current === $line)>{{ $lineName($line) }}</option>
                                @endforeach
                                @if ($kind === 'tag')
                                    <option value="{{ $none }}" @selected($current === $none)>{{ __('m-jahresabschluss::texts.not_company') }}</option>
                                @endif
                            </select>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endforeach
    </x-fold-card>

    <x-fold-card fold="m-jahresabschluss.opening" :title="__('m-jahresabschluss::texts.opening', ['year' => $year])" icon="calendar" folded>
        <p class="card-text">{{ __('m-jahresabschluss::texts.opening_text') }}</p>
        <p class="card-text muted">{{ __('m-jahresabschluss::texts.opening_'.$data['opening_source'], ['title' => $data['opening_document'] ?? '', 'year' => $year - 1]) }}</p>
        <ul class="figure-list">
            @foreach ([...array_map(static fn ($a): array => ['cash:'.$a->id, __('m-jahresabschluss::texts.cash_of', ['name' => $a->name])], $data['accounts']->all()), ...array_map(static fn (string $l): array => [$l, $lineName($l)], \DocHamsterModules\Jahresabschluss\Lines::OPENING)] as [$key, $label])
                <li class="figure-row">
                    <span class="figure-name">{{ $label }}</span>
                    <form method="post" action="{{ route('m.jahresabschluss.opening') }}" data-autosave>
                        @csrf
                        <input type="hidden" name="year" value="{{ $year }}">
                        <input type="hidden" name="line" value="{{ $key }}">
                        <input type="text" name="amount" inputmode="decimal" aria-label="{{ $label }}" value="{{ isset($data['openings'][$key]) ? number_format($data['openings'][$key] / 100, 2, ',', '.') : '' }}" placeholder="0,00">
                    </form>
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
                        <span class="figure-name">{{ $entry->text }} · {{ $amount((int) $entry->amount_minor) }} {{ $data['currency'] }} · {{ $lineName($entry->debit) }} / {{ $lineName($entry->credit) }}</span>
                        <form method="post" action="{{ route('m.jahresabschluss.entry.delete', $entry->id) }}">
                            @csrf
                            <button type="submit" class="control-button" aria-label="{{ __('m-jahresabschluss::texts.remove') }}" data-tooltip="{{ __('m-jahresabschluss::texts.remove') }}"><x-icon name="x" /></button>
                        </form>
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

    @include('m-jahresabschluss::_adjust')

    <x-fold-card fold="m-jahresabschluss.tax" :title="__('m-jahresabschluss::texts.tax')" icon="percentage" folded
        :summary="number_format($rate / 100, 2, ',', '.').' % · '.$settings['currency']">
        <p class="card-text">{{ __('m-jahresabschluss::texts.rate_text') }}</p>
        <form method="post" action="{{ route('m.jahresabschluss.rate') }}" data-autosave>
            @csrf
            <input type="hidden" name="year" value="{{ $year }}">
            <div class="field"><label for="ja-rate">{{ __('m-jahresabschluss::texts.rate', ['year' => $year]) }}</label><input id="ja-rate" type="text" name="rate" inputmode="decimal" value="{{ number_format($rate / 100, 2, ',', '') }}"></div>
        </form>
        <form method="post" action="{{ route('m.jahresabschluss.rate') }}" data-autosave>
            @csrf
            <div class="field"><label for="ja-currency">{{ __('m-jahresabschluss::texts.currency') }}</label><input id="ja-currency" type="text" name="currency" maxlength="3" value="{{ $settings['currency'] }}"></div>
        </form>
    </x-fold-card>
@endsection
