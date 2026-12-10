{{-- Software → Module (D-041, points 10–19): the installed modules (version, rights, on/off, error, update, remove),
     the catalogue's announced modules ("kommt später"), and – for the owner – "Modul hinzufügen": a GitHub address
     or the partner list, looked up only on a click; what was found can be installed after the foreign-code notice. --}}
@php
    $installed = app(\App\Modules\InstalledModules::class)->all();
    // Point 76 (A163): a searched module first, then the suggested ones – loaded by themselves.
    $found = collect([...session('modules.found', []), ...(Gate::allows('modules.manage') ? \App\Http\Controllers\ModuleController::suggested() : [])])->unique('source')->values()->all();
    $manage = Gate::allows('modules.manage');
    $rightNames = static fn (array $rights): string => implode(', ', array_map(static fn (string $r): string => __('modules.rights.'.$r), $rights));
@endphp
<section class="card" id="modules">
    <h2 class="card-head"><x-icon name="puzzle" />{{ __('extensions.kinds.module') }}</h2>
    <p class="card-text">{{ __('extensions.kind_texts.module') }}</p>
    <ul class="pick-list">
        @foreach ($installed as $key => $entry)
            @php
                $m = $entry['manifest'];
                $newer = ($entry['latest']['version'] ?? null) !== null && version_compare($entry['latest']['version'], (string) $m['version'], '>');
                // Point 79 (A174): the newer version needs a newer docHamster – no button, a hint instead.
                $blocked = $newer && \App\Modules\Manifest::tooNew((int) ($entry['latest']['level'] ?? 1));
            @endphp
            <li class="pick-row is-static">
                <span class="row-icon"><x-icon name="puzzle" /></span>
                <span>
                    <strong>{{ $m['name'] }}</strong>
                    <small>{{ __('modules.by', ['provider' => $m['provider'], 'version' => $m['version']]) }} · {{ $entry['rights'] === [] ? __('modules.granted_none') : __('modules.granted', ['rights' => $rightNames($entry['rights'])]) }}</small>
                    @if ($entry['error'])<small class="error">{{ $entry['error'] }}</small>@endif
                    @if ($blocked)<small class="error">{{ __('modules.needs_core_update', ['version' => $entry['latest']['version']]) }}</small>@endif
                </span>
                @if ($newer)<span class="pill pill-new">{{ __('modules.available') }}</span>@endif
                {{-- Point 80 (A175): the same button as "Aktualisieren" at a version of docHamster. --}}
                @if ($newer && ! $blocked && $manage)
                    <button type="button" class="button-small" data-dialog-open="module-update-{{ $key }}">{{ __('modules.update') }}</button>
                @endif
                <span @class(['pill', 'pill-ok' => $entry['enabled'], 'pill-warning' => ! $entry['enabled'] && $entry['error']])>{{ __($entry['enabled'] ? 'modules.pill_on' : ($entry['error'] ? 'modules.pill_error' : 'modules.pill_off')) }}</span>
                @if ($manage)
                    <span class="row-actions">
                        <form method="post" action="{{ route('modules.toggle', $key) }}">
                            @csrf
                            <button type="submit" class="control-button" aria-label="{{ __($entry['enabled'] ? 'modules.off' : 'modules.on') }}" data-tooltip="{{ __($entry['enabled'] ? 'modules.off' : 'modules.on') }}"><x-icon name="power" /></button>
                        </form>
                        <button type="button" class="control-button control-danger" data-dialog-open="module-remove-{{ $key }}" aria-label="{{ __('modules.remove') }}" data-tooltip="{{ __('modules.remove') }}"><x-icon name="trash" /></button>
                    </span>
                @endif
            </li>
        @endforeach
        @foreach ($modules as $row)
            <li class="pick-row is-static">
                <span class="row-icon"><x-icon name="puzzle" /></span>
                <span>
                    <strong>{{ \App\Http\Controllers\ExtensionController::name($row['ext']) }}</strong>
                    <small>{{ \App\Http\Controllers\ExtensionController::text($row['ext']) }} · {{ __('extensions.later') }}</small>
                </span>
                <span class="pill">{{ __('extensions.later_pill') }}</span>
            </li>
        @endforeach
        @if ($installed === [] && $modules === [])
            <x-empty tag="li" icon="puzzle" :text="__('extensions.no_modules')" />
        @endif
    </ul>

</section>

    @if ($manage)
    <section class="card">
        <h2 class="card-head"><x-icon name="download" />{{ __('modules.add_title') }}
            {{-- Point 76 (A162): like "Update" at the version – a round arrow at the right. --}}
            <form method="post" action="{{ route('modules.partners') }}" class="card-action">
                @csrf
                <button type="submit" class="control-button" aria-label="{{ __('modules.partners') }}" data-tooltip="{{ __('modules.partners') }}"><x-icon name="refresh" /></button>
            </form>
        </h2>
        <p class="card-text">{{ __('modules.add_text') }}</p>
        <form method="post" action="{{ route('modules.find') }}">
            @csrf
            <div class="field-row is-full"><input type="url" name="address" inputmode="url" placeholder="https://github.com/…" aria-label="{{ __('modules.address') }}" required><button type="submit"><x-icon name="search" />{{ __('modules.find') }}</button></div>
        </form>
        @if ($found === [])
            <p class="card-note">{{ __('modules.partners_text') }}</p>
        @else
            <h3>{{ __('modules.found') }}</h3>
            <p class="card-note">{{ __('modules.partners_text') }}</p>
            <ul class="pick-list">
                @foreach ($found as $i => $hit)
                    <li class="pick-row is-static">
                        <span class="row-icon"><x-icon name="puzzle" /></span>
                        <span>
                            <strong>{{ $hit['manifest']['name'] }}</strong>
                            <small>{{ $hit['manifest']['description'] }}</small>
                            <small>{{ __('modules.by', ['provider' => $hit['manifest']['provider'], 'version' => $hit['manifest']['version']]) }} · {{ $hit['source'] }}</small>
                        </span>
                        @if (isset($installed[$hit['manifest']['key']]))
                            <span class="pill pill-ok">{{ __('updates.installed_badge') }}</span>
                        @elseif (\App\Modules\Manifest::tooNew((int) ($hit['manifest']['api_level'] ?? 1)))
                            <small class="error">{{ __('modules.needs_core', ['name' => $hit['manifest']['name']]) }}</small>
                        @else
                            <button type="button" class="button-small" data-dialog-open="module-install-{{ $i }}"><x-icon name="download" />{{ __('modules.install') }}</button>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
    @endif

@if ($manage)
    @include('modules._dialogs')
@endif
