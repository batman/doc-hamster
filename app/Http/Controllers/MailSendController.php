<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Audit\AuditLog;
use App\Domain\Auth\User;
use App\Domain\Documents\ShareLink;
use App\Domain\Mail\MailboxError;
use App\Domain\Mail\MailInbox;
use App\Domain\Mail\MailSend;
use App\Domain\Org\CurrentOrg;
use App\Http\Controllers\Concerns\ScopesDocuments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Point 65: "Per E-Mail senden" in the selection bar – the picked documents to one or more contacts of the Mail-Eingang
 * (only those: the list under Einstellungen → E-Mail). Only what the person may see; needs the right to export.
 */
final class MailSendController
{
    use ScopesDocuments;

    public function send(Request $request, AuditLog $audit, CurrentOrg $org): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:500'],
            'ids.*' => ['string', 'max:26'],
            'to' => ['required', 'array', 'min:1', 'max:20'],
            'to.*' => ['string', 'max:254'],
            'subject' => ['nullable', 'string', 'max:200'],
            'text' => ['nullable', 'string', 'max:5000'],
        ]);
        $inbox = MailInbox::current();
        if (! $inbox->sendReady()) {
            return response()->json(['message' => __('mail_send.not_ready')], 422);
        }
        $contacts = [];
        foreach ($inbox->contactList() as $contact) {
            $contacts[$contact['address']] = $contact;
        }
        $to = [];
        foreach ($data['to'] as $address) {
            $address = mb_strtolower(trim($address));
            if (! isset($contacts[$address])) {
                return response()->json(['message' => __('mail_send.unknown_contact', ['address' => $address])], 422);
            }
            $to[$address] = $contacts[$address];
        }
        $documents = $this->visible($request)->whereKey($data['ids'])->with('files')->get();
        abort_if($documents->isEmpty(), 404);
        $subject = trim((string) ($data['subject'] ?? ''));
        if ($subject === '') {
            $subject = $documents->count() === 1 ? (string) $documents->first()->title : (string) trans_choice('mail_send.subject_many', $documents->count(), ['count' => $documents->count()]);
        }
        $userId = $this->userId($request);
        $user = $request->user();
        $days = $org->organization()->settings_json['share_link_days'] ?? null;
        try {
            $result = MailSend::send($inbox, $documents, array_values($to), $subject, (string) ($data['text'] ?? ''), $userId,
                $user instanceof User ? $user->email : null, is_int($days) ? $days : ShareLink::DEFAULT_DAYS);
        } catch (MailboxError $error) {
            return response()->json(['message' => __('mail_send.failed', ['message' => $error->getMessage()])], 422);
        }
        $audit->record('documents.mailed', orgId: $org->id(), userId: $userId, meta: ['documents' => $documents->count(), 'to' => array_keys($to), 'links' => $result['links']], ip: $request->ip());

        return response()->json(['message' => trans_choice($result['links'] ? 'mail_send.sent_links' : 'mail_send.sent', count($to), ['count' => count($to), 'to' => implode(', ', array_map(
            static fn (array $c): string => $c['name'] !== '' ? $c['name'] : $c['address'], array_values($to)))])]);
    }
}
