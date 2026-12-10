{{-- Point 82: assets with their useful life – the module books the depreciation each year (A184) – and bookings split
     over several lines (A185). Included by settings.blade.php. --}}
@php
    $splits = $data['splits'];
    $byId = [];
    foreach ($data['rows'] as $row) {
        $byId[$row['booking']->id] = $row['booking'];
    }
    $label = static fn ($b): string => $b->booking_date->format('d.m.Y').' · '.($b->counterparty ?? $b->purpose ?? '–').' · '.$b->signedAmount();
@endphp

<x-fold-card fold="m-jahresabschluss.assets" :title="__('m-jahresabschluss::texts.assets')" icon="building" folded :summary="(string) count($assets)">
    <p class="card-text">{{ __('m-jahresabschluss::texts.assets_text') }}</p>
    @if ($assets !== [])
        <ul class="figure-list">
            @foreach ($assets as $asset)
                @php($now = \DocHamsterModules\Jahresabschluss\Depreciation::forYear((int) $asset->cost_minor, (int) $asset->first_year, (int) $asset->years, $year))
                <li class="figure-row">
                    <span class="figure-name">{{ $asset->name }} · {{ $amount((int) $asset->cost_minor) }} {{ $data['currency'] }} · {{ __('m-jahresabschluss::texts.asset_life', ['from' => $asset->first_year, 'years' => $asset->years]) }}
                        <small class="muted">{{ __('m-jahresabschluss::texts.asset_year', ['year' => $year, 'amount' => $amount($now)]) }}</small></span>
                    <form method="post" action="{{ route('m.jahresabschluss.asset.delete', $asset->id) }}">
                        @csrf
                        <input type="hidden" name="year" value="{{ $year }}">
                        <button type="submit" class="control-button" aria-label="{{ __('m-jahresabschluss::texts.remove') }}" data-tooltip="{{ __('m-jahresabschluss::texts.remove') }}"><x-icon name="x" /></button>
                    </form>
                </li>
            @endforeach
        </ul>
    @endif
    <form method="post" action="{{ route('m.jahresabschluss.asset') }}">
        @csrf
        <input type="hidden" name="year" value="{{ $year }}">
        <div class="field"><label for="ja-asset-name">{{ __('m-jahresabschluss::texts.asset_name') }}</label><input id="ja-asset-name" type="text" name="name" maxlength="120" required></div>
        <div class="field"><label for="ja-asset-cost">{{ __('m-jahresabschluss::texts.asset_cost') }}</label><input id="ja-asset-cost" type="text" name="cost" inputmode="decimal" required placeholder="0,00"></div>
        <div class="field"><label for="ja-asset-first">{{ __('m-jahresabschluss::texts.asset_first') }}</label><input id="ja-asset-first" type="number" name="first_year" min="2000" max="2100" required value="{{ $year }}"></div>
        <div class="field"><label for="ja-asset-years">{{ __('m-jahresabschluss::texts.asset_years') }}</label><input id="ja-asset-years" type="number" name="years" min="1" max="100" required></div>
        <button type="submit"><x-icon name="plus" />{{ __('m-jahresabschluss::texts.add_asset') }}</button>
    </form>
</x-fold-card>

<x-fold-card fold="m-jahresabschluss.splits" :title="__('m-jahresabschluss::texts.splits')" icon="git-branch" folded
    :summary="(string) count(array_intersect_key($splits, $byId))">
    <p class="card-text">{{ __('m-jahresabschluss::texts.splits_text') }}</p>
    @if (array_intersect_key($splits, $byId) !== [])
        <ul class="figure-list">
            @foreach (array_intersect_key($splits, $byId) as $bookingId => $parts)
                @foreach ($parts as $part)
                    <li class="figure-row">
                        <span class="figure-name">{{ $label($byId[$bookingId]) }} → {{ $lineName($part->line) }} {{ $amount((int) $part->amount_minor) }}</span>
                        <form method="post" action="{{ route('m.jahresabschluss.split.delete', $part->id) }}">
                            @csrf
                            <input type="hidden" name="year" value="{{ $year }}">
                            <button type="submit" class="control-button" aria-label="{{ __('m-jahresabschluss::texts.remove') }}" data-tooltip="{{ __('m-jahresabschluss::texts.remove') }}"><x-icon name="x" /></button>
                        </form>
                    </li>
                @endforeach
            @endforeach
        </ul>
    @endif
    @if ($byId !== [])
        <form method="post" action="{{ route('m.jahresabschluss.split') }}">
            @csrf
            <input type="hidden" name="year" value="{{ $year }}">
            <div class="field"><label for="ja-split-booking">{{ __('m-jahresabschluss::texts.split_booking') }}</label>
                <select id="ja-split-booking" name="subject_id" required>
                    @foreach ($data['rows'] as $row)
                        <option value="{{ $row['booking']->id }}" @selected(old('subject_id') === $row['booking']->id)>{{ $label($row['booking']) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field"><label for="ja-split-line">{{ __('m-jahresabschluss::texts.split_line') }}</label>
                <select id="ja-split-line" name="line" required>
                    @foreach ($bookable as $line)
                        <option value="{{ $line }}" @selected(old('line') === $line)>{{ $lineName($line) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field"><label for="ja-split-amount">{{ __('m-jahresabschluss::texts.split_amount') }}</label><input id="ja-split-amount" type="text" name="amount" inputmode="decimal" required placeholder="0,00"></div>
            <button type="submit"><x-icon name="plus" />{{ __('m-jahresabschluss::texts.add_split') }}</button>
        </form>
    @endif
</x-fold-card>
