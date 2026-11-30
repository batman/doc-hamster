{{-- The Papierkorb as a window (window system): it opens on the right from its row among the folders in Dokumente.
     It behaves like a folder (point 77): rows drag onto a folder row to come back there (A135), the restore button puts one back
     where it was, deleting here is for good after a confirm (A137), "Papierkorb leeren" names the count (A136) and can be
     undone for a while (point 207, ⋯ menu). Point 60: list, small or large icons (Umschalter like the folder views);
     point 61: each row says when, by whom and through which proposal; point 58: a click opens it read-only beside it. --}}
@extends('layouts.app')

@section('title', $name)

@section('main_class', 'page-windows')

@section('content')
    <div class="windows" data-windows>
    <x-window :title="$name" icon="trash" kind="trash" :url="route('documents.trash', ['view' => $view])" :close="route('documents.index')">
        @if ($count > 0)
            <x-slot:actions>
                <div class="toolbar">
                    <form class="switcher" data-view-switch role="group" aria-label="{{ __('documents.view') }}" method="post" action="{{ route('documents.trash.view') }}">
                        @csrf
                        @foreach ($views as $mode)
                            <button type="submit" name="view" value="{{ $mode }}" aria-pressed="{{ $mode === $view ? 'true' : 'false' }}"><x-icon :name="\App\Http\Documents\DocumentListing::VIEWS[$mode]" />{{ __('documents.views.'.$mode) }}</button>
                        @endforeach
                    </form>
                    <button type="button" class="icon-button" data-dialog-open="trash-empty" aria-label="{{ __('documents.bulk.empty') }}" data-tooltip="{{ __('documents.bulk.empty') }}"><x-icon name="trash-x" /></button>
                </div>
            </x-slot:actions>
        @endif
        @if ($emptied !== [])
            {{-- Point 207: each emptying can be undone until its period ends – here in the ⋯ menu, also after a reload. --}}
            <x-slot:menu>
                @foreach ($emptied as $batch)
                    <button type="submit" class="menu-item" form="trash-unempty-{{ $loop->index }}"><x-icon name="arrow-back-up" /><span>{{ trans_choice('documents.bulk.unempty', $batch['count'], ['count' => $batch['count'], 'date' => $batch['until']->format('d.m.')]) }}</span></button>
                @endforeach
            </x-slot:menu>
            @foreach ($emptied as $batch)
                <form id="trash-unempty-{{ $loop->index }}" method="post" action="{{ route('documents.trash.unempty') }}" data-bulk-form hidden>
                    @csrf
                    <input type="hidden" name="batch" value="{{ $batch['batch'] }}">
                </form>
            @endforeach
        @endif
        @if (session('status'))
            <div class="toast" role="status" data-toast><x-icon name="circle-check" /><span>{{ session('status') }}</span></div>
        @endif
        @if ($documents->isEmpty())
            <x-empty icon="trash" :text="__('empty.trash')" />
        @else
            @if ($view === 'list')
                <ul class="view-list trash-list">
                    @foreach ($documents as $document)
                        <li data-doc="{{ $document->id }}" data-trashed @if ($open?->id === $document->id) class="is-open" @endif>
                            @include('documents._type-icon')
                            <span class="trash-title">
                                <a href="{{ route('documents.trash.show', [$document->id, 'view' => $view]) }}" data-window><span data-doc-title>{{ $document->title }}</span></a>
                                <small class="muted">{{ \App\Domain\Documents\TrashInfo::line($document, $trashInfo[$document->id] ?? null) }}</small>
                            </span>
                            <span class="row-actions">
                                <form method="post" action="{{ route('documents.restore', $document->id) }}" data-bulk-form>
                                    @csrf
                                    <button type="submit" class="control-button" aria-label="{{ __('documents.restore') }}: {{ $document->title }}" data-tooltip="{{ __('documents.restore') }}"><x-icon name="arrow-back-up" /></button>
                                </form>
                                <form method="post" action="{{ route('documents.bulk.purge') }}" data-bulk-form data-confirm-title="{{ __('documents.bulk.purge_title') }}" data-confirm="{{ trans_choice('documents.bulk.purge_text', 1, ['count' => 1, 'title' => $document->title]) }}" data-confirm-ok="{{ __('documents.bulk.purge') }}">
                                    @csrf
                                    <input type="hidden" name="ids[]" value="{{ $document->id }}">
                                    <button type="submit" class="control-button control-danger" aria-label="{{ __('documents.bulk.purge') }}: {{ $document->title }}" data-tooltip="{{ __('documents.bulk.purge') }}"><x-icon name="trash-x" /></button>
                                </form>
                            </span>
                        </li>
                    @endforeach
                </ul>
            @else
                <ul class="view-tiles view-{{ $view }}">
                    @foreach ($documents as $document)
                        <li data-doc="{{ $document->id }}" data-trashed @if ($open?->id === $document->id) class="is-open" @endif>
                            <a href="{{ route('documents.trash.show', [$document->id, 'view' => $view]) }}" data-window data-tooltip="{{ \App\Domain\Documents\TrashInfo::line($document, $trashInfo[$document->id] ?? null) }}">
                                @if ($view === 'large')
                                    @include('documents._thumb')
                                @else
                                    <span class="thumb-frame"><x-icon :name="$document->files->first()?->typeIcon() ?? 'file-text'" /></span>
                                @endif
                                <span class="name">{{ $document->title }}</span>
                                <span class="muted">{{ $document->deleted_at?->format('d.m.Y') }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        @endif

        @if ($count > 0)
            @include('documents._trash-empty')
        @endif
    </x-window>

    @if ($open)
        @include('documents._trash-detail', ['document' => $open])
    @endif
    </div>
@endsection
