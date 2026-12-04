<?php

declare(strict_types=1);

namespace App\Domain\Mail;

use App\Domain\Documents\Document;
use App\Domain\Documents\DocumentZip;
use App\Domain\Documents\ShareLink;
use App\Domain\Log\LogEntry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Point 65: picked documents go out by e-mail to contacts of the Mail-Eingang, through its outgoing server. One file
 * is attached as it is, several become one ZIP; too big for an e-mail (A145), the e-mail carries a download link per
 * document instead. Answers go to "Antworten gehen an" or the sender's own address (A147); under the text the
 * footer (A149). Every sent e-mail is in the Logbuch (A146). Runs while the person clicks (D-020), no cron.
 */
final class MailSend
{
    /** A145: above this the files go as links – most mail servers take 20–25 MB, encoding adds a third. */
    public const int MAX_BYTES = 15 * 1024 * 1024;

    /**
     * @param  Collection<int, Document>  $documents  with their files loaded
     * @param  list<array{name: string, address: string}>  $to
     * @return array{links: bool} links: the documents went as download links
     */
    public static function send(MailInbox $inbox, Collection $documents, array $to, string $subject, string $text, string $userId, ?string $ownAddress, int $linkDays): array
    {
        $bytes = (int) $documents->sum(static fn (Document $d): int => (int) $d->files->sum('size'));
        $links = $bytes > self::MAX_BYTES;
        $replyTo = $inbox->replyTo($ownAddress);
        $body = trim($text);
        $attachments = [];
        $temp = null;
        if ($links) {
            $body .= ($body !== '' ? "\n\n" : '').__('mail_send.links_intro', ['days' => $linkDays])."\n";
            foreach ($documents as $document) {
                [, $token] = ShareLink::issue($document, $userId, $linkDays);
                $body .= "\n".$document->title."\n".route('shares.open', $token)."\n";
            }
        } elseif ($documents->count() === 1 && ($document = $documents->first()) !== null && $document->files->count() === 1 && ($file = $document->files->first()) !== null) {
            $attachments[] = ['path' => Storage::disk('local')->path($file->path), 'name' => DocumentZip::safe($file->downloadName($document->title)), 'mime' => $file->mime];
        } else {
            $temp = (string) tempnam(sys_get_temp_dir(), 'dh-send-');
            $out = fopen($temp, 'wb');
            if ($out !== false) {
                DocumentZip::write($out, DocumentZip::entries($documents, static fn (): string => ''));
                fclose($out);
            }
            $attachments[] = ['path' => $temp, 'name' => DocumentZip::safe((string) __('documents.zip.picked_name')).'.zip', 'mime' => 'application/zip'];
        }
        $footer = $inbox->footer($replyTo);
        try {
            MailReply::deliver($inbox, [
                'to' => array_map(MailContacts::line(...), $to),
                'subject' => $subject,
                'text' => ($body !== '' ? $body."\n\n" : '').'-- '."\n".$footer,
                'reply_to' => $replyTo,
                'attachments' => $attachments,
                'auto' => false,
            ]);
        } finally {
            if ($temp !== null) {
                @unlink($temp);
            }
        }
        LogEntry::write('general', 'event', (string) trans_choice('mail_send.log', $documents->count(), [
            'count' => $documents->count(),
            'to' => implode(', ', array_column($to, 'address')),
            'titles' => implode(', ', $documents->map(static fn (Document $d): string => '„'.$d->title.'“')->all()),
        ]), 'mail.sent', $inbox->org_id, $userId);

        return ['links' => $links];
    }
}
