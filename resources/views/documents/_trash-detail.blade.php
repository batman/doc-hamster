{{-- Point 58: a document of the Papierkorb as a window beside it – only to look at (nothing can be changed here), with
     "Herunterladen" and "Wiederherstellen" as its two buttons. Point 61: when, by whom and through which proposal. --}}
@php
    $file = $document->files->first();
    $isPdf = $file?->mime === 'application/pdf';
    $isText = \App\Domain\Documents\TextDocument::isText($file);
    $close = route('documents.trash', ['view' => $view]);
    $info = \App\Domain\Documents\TrashInfo::for(collect([$document]))[$document->id] ?? null;
@endphp
<x-window :title="$document->title" icon="file-text" kind="detail" :url="route('documents.trash.show', [$document->id, 'view' => $view])" fit="medium" content="detail" :close="$close" class="win-detail">
    <x-slot:actions>
        <div class="toolbar">
            <form method="post" action="{{ route('documents.restore', $document->id) }}">
                @csrf
                <button type="submit" class="icon-button" aria-label="{{ __('documents.restore') }}" data-tooltip="{{ __('documents.restore') }}"><x-icon name="arrow-back-up" /></button>
            </form>
            @if ($file)
                <a class="icon-button" href="{{ route('documents.download', $file->id) }}" aria-label="{{ __('documents.download') }}" data-tooltip="{{ __('documents.download') }}"><x-icon name="download" /></a>
            @endif
        </div>
    </x-slot:actions>

    <div class="notice">{{ __('documents.trash_detail.readonly') }}</div>

    @if ($file?->isImage())
        <span class="thumb-frame detail-doc"><img class="thumb" src="{{ route('documents.file', $file->id) }}" alt="" draggable="false"></span>
    @elseif ($isText)
        <pre class="plain-text-view text-doc">{{ strip_tags(\App\Domain\Documents\TextDocument::display($file)) }}</pre>
    @elseif ($isPdf)
        <span class="thumb-frame detail-doc" tabindex="0" data-pdf="{{ route('documents.file', $file->id) }}" data-transforms="{}">
            @if ($file->thumb_path)
                <img class="thumb" src="{{ $file->thumbUrl() }}" alt="" draggable="false">
            @else
                <x-icon :name="$file->typeIcon()" />
            @endif
        </span>
    @elseif ($file)
        @include('documents._thumb', ['frameClass' => 'detail-doc'])
    @endif

    <dl class="detail-facts">
        <dt>{{ __('documents.trash_detail.deleted') }}</dt><dd>{{ \App\Domain\Documents\TrashInfo::line($document, $info) }}</dd>
        <dt>{{ __('documents.trash_detail.was_in') }}</dt><dd>{{ $document->folder_id === null ? __('documents.trash_detail.inbox') : ($document->folder?->name ?? '–') }}</dd>
        <dt>{{ __('documents.facts.uploaded') }}</dt><dd>{{ $document->created_at->format('d.m.Y H:i') }}</dd>
        <dt>{{ __('receipt_date.label') }}</dt><dd>{{ \App\Domain\Documents\ReceiptDate::missing($document) ? '–' : $document->dateBy('doc')->format('d.m.Y') }}</dd>
        @if ($document->original_name)
            <dt>{{ __('documents.trash_detail.original_name') }}</dt><dd>{{ $document->original_name }}</dd>
        @endif
        <dt>{{ __('documents.facts.type') }}</dt><dd>{{ $file?->mime ?? '–' }}</dd>
    </dl>
</x-window>
