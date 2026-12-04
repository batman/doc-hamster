<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Auth\User;
use App\Domain\Log\LogEntry;
use App\Domain\Mail\MailContacts;
use App\Domain\Mail\MailFetch;
use App\Domain\Mail\MailInbox;
use App\Domain\Org\CurrentOrg;
use App\Http\Badges;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Point 48: Einstellungen → Eingang → E-Mail (the mailbox the person made at their mail provider: server, port, user,
 * password – stored encrypted; what becomes a document; who may send) and the fetch – the button in the Posteingang
 * (A118) and the automatic one when the Posteingang opens (A124). No cron job yet.
 */
final class MailInboxController
{
    public function show(): View
    {
        $inbox = MailInbox::current();

        return view('settings.mail', [
            'inbox' => $inbox,
            'members' => array_keys(array_filter($inbox->allowed(), static fn (?string $user): bool => $user !== null)),
            'canManage' => Gate::allows('settings.manage'),
            'ownEmail' => ($user = auth()->user()) instanceof User ? $user->email : null, // A147: placeholder of "Antworten gehen an"
        ]);
    }

    /** Every choice saves at once (form[data-autosave]); an empty password keeps the saved one. */
    public function save(Request $request, CurrentOrg $org): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'host' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9.\-]*$/'],
            'port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'security' => ['required', Rule::in(MailInbox::SECURITY)],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:500'],
            'with_attachments' => ['required', Rule::in(MailInbox::WITH)],
            'without_attachments' => ['required', Rule::in(MailInbox::WITHOUT)],
            'senders' => ['nullable', 'string', 'max:20000'],
            'reply_enabled' => ['nullable', 'boolean'],
            'reply_text' => ['nullable', 'string', 'max:5000'],
            'smtp_host' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9.\-]*$/'],
            'smtp_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'smtp_security' => ['nullable', Rule::in(MailInbox::SECURITY)],
            'after_fetch' => ['nullable', Rule::in(MailInbox::AFTER)],
            'reject_reply' => ['nullable', 'boolean'],
            'contacts' => ['nullable', 'string', 'max:20000'],
            'reply_to' => ['nullable', 'string', 'max:254', 'email'],
            'footer_text' => ['nullable', 'string', 'max:2000'],
        ]);
        $smtpSecurity = (string) ($data['smtp_security'] ?? 'ssl');
        $inbox = MailInbox::current();
        $was = $inbox->exists && $inbox->enabled;
        $inbox->fill([
            'enabled' => (bool) $data['enabled'],
            'host' => mb_strtolower(trim((string) ($data['host'] ?? ''))),
            'port' => (int) ($data['port'] ?? 0) ?: ($data['security'] === 'ssl' ? 993 : 143),
            'security' => $data['security'],
            'username' => trim((string) ($data['username'] ?? '')),
            'with_attachments' => $data['with_attachments'],
            'without_attachments' => $data['without_attachments'],
            'senders' => implode("\n", MailInbox::addresses((string) ($data['senders'] ?? ''))),
            'reply_enabled' => (bool) ($data['reply_enabled'] ?? false),
            'reply_text' => trim((string) ($data['reply_text'] ?? '')) ?: null,
            'smtp_host' => mb_strtolower(trim((string) ($data['smtp_host'] ?? ''))),
            'smtp_port' => (int) ($data['smtp_port'] ?? 0) ?: ($smtpSecurity === 'ssl' ? 465 : 587),
            'smtp_security' => $smtpSecurity,
            'after_fetch' => (string) ($data['after_fetch'] ?? 'move'),
            'reject_reply' => (bool) ($data['reject_reply'] ?? true),
            'contacts' => MailContacts::normalize((string) ($data['contacts'] ?? '')) ?: null,
            'reply_to' => mb_strtolower(trim((string) ($data['reply_to'] ?? ''))) ?: null,
            // A149: the default stays the default (null) until somebody writes another text.
            'footer_text' => ($footer = trim(str_replace("\r\n", "\n", (string) ($data['footer_text'] ?? '')))) !== '' && $footer !== __('mail_send.footer_default') ? $footer : null,
        ]);
        if (($data['password'] ?? '') !== '') {
            $inbox->password = (string) $data['password'];
        }
        $inbox->user_id ??= $org->membership()->user_id;
        $inbox->save();
        if ($inbox->enabled !== $was) {
            LogEntry::write('general', 'event', (string) __($inbox->enabled ? 'mail_inbox.log.on' : 'mail_inbox.log.off'), 'mail.switched', $org->id(), $org->membership()->user_id);
        }

        return $this->answer($request, (string) __('mail_inbox.saved'));
    }

    public function test(Request $request): JsonResponse|RedirectResponse
    {
        $inbox = MailInbox::current();
        if ($inbox->host === '' || $inbox->username === '' || (string) $inbox->password === '') {
            return $this->answer($request, (string) __('mail_inbox.test_incomplete'), ['ok' => false], 422);
        }
        [$ok, $message] = MailFetch::test($inbox);

        return $this->answer($request, $message, ['ok' => $ok], $ok ? 200 : 422);
    }

    /** "Postfach abrufen" (A118); auto=1 is the fetch when the Posteingang opens (A124) – only when due, quiet otherwise. */
    public function fetch(Request $request): JsonResponse|RedirectResponse
    {
        $inbox = MailInbox::current();
        if (! $inbox->ready()) {
            return $this->answer($request, (string) __('mail_inbox.not_ready'), ['documents' => 0], 422);
        }
        if ($request->boolean('auto') && ! $inbox->due()) {
            return $this->answer($request, '', ['documents' => 0]);
        }
        $result = MailFetch::run($inbox);
        if ($result['documents'] > 0) {
            Badges::forget();
        }
        if ($result['error'] !== null) {
            return $this->answer($request, (string) __('mail_inbox.fetch_failed', ['message' => $result['error']]), $result, 422);
        }
        $message = $result['mails'] === 0
            ? (string) __('mail_inbox.fetch_none')
            : trans_choice('mail_inbox.fetch_done', $result['documents'], ['count' => $result['documents']])
                .($result['rejected'] > 0 ? ' '.trans_choice('mail_inbox.fetch_rejected', $result['rejected'], ['count' => $result['rejected']]) : '')
                .($result['more'] ? ' '.__('mail_inbox.fetch_more') : '');

        return $this->answer($request, $message, $result);
    }

    /** @param  array<string, mixed>  $extra */
    private function answer(Request $request, string $message, array $extra = [], int $status = 200): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, ...$extra], $status);
        }

        return $status === 200 ? back()->with('status', $message) : back()->withErrors(['mail' => $message]);
    }
}
