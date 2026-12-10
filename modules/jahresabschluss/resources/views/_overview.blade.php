{{-- Point 74/77: checks, downloads and the preview – on the settings page and in the read-only window. Needs $year,
     $data and $nav (the route of the page, for the year arrows). --}}
@php
    $r = $data['result'];
    $cur = $data['currency'];
    $money = static fn (int $minor): string => \DocHamsterModules\Jahresabschluss\Report::amount($minor);
@endphp
<section class="card">
    <h2 class="card-head"><x-icon name="calculator" />{{ __('m-jahresabschluss::texts.title', ['year' => $year]) }}
        <a class="control-button" href="{{ route($nav, ['year' => $year - 1]) }}" aria-label="{{ __('m-jahresabschluss::texts.prev_year') }}" data-tooltip="{{ __('m-jahresabschluss::texts.prev_year') }}"><x-icon name="chevron-left" /></a>
        <a class="control-button" href="{{ route($nav, ['year' => $year + 1]) }}" aria-label="{{ __('m-jahresabschluss::texts.next_year') }}" data-tooltip="{{ __('m-jahresabschluss::texts.next_year') }}"><x-icon name="chevron-right" /></a>
    </h2>
    <p class="card-text">{{ __('m-jahresabschluss::texts.intro') }}</p>
    <div class="actions">
        <a class="button" href="{{ route('m.jahresabschluss.pdf', ['year' => $year]) }}"><x-icon name="file-type-pdf" />{{ __('m-jahresabschluss::texts.pdf') }}</a>
        <a class="button button-quiet" href="{{ route('m.jahresabschluss.csv', ['year' => $year]) }}"><x-icon name="download" />{{ __('m-jahresabschluss::texts.csv') }}</a>
    </div>
    <h3>{{ __('m-jahresabschluss::texts.checks') }}</h3>
    <ul class="figure-list">
        @foreach (['opening', 'balance', 'transfers', 'cash', 'unassigned', 'unclear', 'rate'] as $check)
            @php($value = $r['checks'][$check])
            <li class="figure-row">
                <span class="figure-name">{{ __('m-jahresabschluss::texts.check.'.$check) }}</span>
                <span>
                    @if ($value === 0)
                        <span class="pill pill-ok">OK</span>
                    @elseif ($check === 'rate')
                        <span class="pill pill-warning">{{ __('m-jahresabschluss::texts.rate_missing') }}</span>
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
    @php($auto = count(array_filter($data['rows'], static fn (array $row): bool => $row['auto'])))
    @if ($auto > 0)
        <p class="card-text">{{ __('m-jahresabschluss::texts.auto_note', ['count' => $auto]) }}</p>
    @endif
    <p class="card-text muted">{{ __('m-jahresabschluss::texts.opening_'.$data['opening_source'], ['title' => $data['opening_document'] ?? '', 'year' => $year - 1]) }}</p>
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
        @foreach ($r['not_assigned'] as $side => $value)
            @continue($value === 0)
            <li class="figure-row"><span class="figure-name">{{ __('m-jahresabschluss::texts.not_assigned_'.$side) }}</span><span class="pill pill-warning">{{ $money($value) }}</span></li>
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

