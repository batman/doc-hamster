{{-- Point 65: "Per E-Mail senden" – one dialog per page, opened by [data-pick-mail] in the selection bar of any document
     list (modules/mail-send.js puts the picked ids in). Only contacts of the Mail-Eingang (Einstellungen → E-Mail) can be
     chosen; one document goes as its file, several as one ZIP, too big as download links (A145). --}}
@php($mailContacts = \App\Domain\Mail\MailInbox::current()->contactList())
<div class="dialog-backdrop" data-dialog="mail-send" data-mail-send hidden
     data-how="{{ __('mail_send.how_many') }}" data-pick-one="{{ __('mail_send.pick_one') }}" data-failed="{{ __('mail_send.failed', ['message' => '']) }}">
    <div class="dialog" role="dialog" aria-modal="true" aria-labelledby="mail-send-title">
        <h2 id="mail-send-title">{{ __('mail_send.title') }}</h2>
        @if ($mailContacts === [])
            <p class="notice">{{ __('mail_send.no_contacts') }}</p>
            @can('settings.manage')
                <div class="dialog-actions">
                    <a class="button" href="{{ route('inbox.mail') }}" data-window data-dialog-close><x-icon name="address-book" />{{ __('mail_send.to_settings') }}</a>
                </div>
            @endcan
        @else
            <form method="post" action="{{ route('documents.mail') }}" data-mail-send-form>
                @csrf
                <fieldset>
                    <legend>{{ __('mail_send.to') }}</legend>
                    <div class="chips" role="group" aria-label="{{ __('mail_send.to') }}">
                        @foreach ($mailContacts as $contact)
                            <label class="chip" data-tooltip="{{ $contact['address'] }}"><input type="checkbox" name="to[]" value="{{ $contact['address'] }}"><span>{{ $contact['name'] !== '' ? $contact['name'] : $contact['address'] }}</span></label>
                        @endforeach
                    </div>
                </fieldset>
                <div class="field">
                    <label for="mail-send-subject">{{ __('mail_send.subject') }}</label>
                    <input id="mail-send-subject" name="subject" maxlength="200" placeholder="{{ __('mail_send.subject_hint') }}">
                </div>
                <div class="field">
                    <label for="mail-send-text">{{ __('mail_send.text') }}</label>
                    <textarea id="mail-send-text" name="text" rows="4" maxlength="5000" placeholder="{{ __('mail_send.text_placeholder') }}"></textarea>
                </div>
                <p class="field-hint" data-mail-send-how></p>
                <p class="field-hint">{{ __('mail_send.big_hint') }}</p>
                <div class="dialog-actions">
                    <button type="submit"><x-icon name="send" />{{ __('mail_send.send') }}</button>
                </div>
            </form>
        @endif
    </div>
</div>
