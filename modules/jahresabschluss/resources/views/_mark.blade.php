{{-- A170: "nicht abzugsfähig" for a booking, a receipt ($id, $line) or a Grund/tag ($kind) – saves at once. --}}
<form method="post" action="{{ route('m.jahresabschluss.mark') }}" data-autosave>
    @csrf
    <input type="hidden" name="subject_id" value="{{ $id }}">
    <input type="hidden" name="line" value="{{ $line }}">
    @isset($kind)<input type="hidden" name="kind" value="{{ $kind }}">@endisset
    <label class="muted"><input type="checkbox" name="nd" value="1" @checked($on)> {{ __('m-jahresabschluss::texts.nd') }}</label>
</form>
