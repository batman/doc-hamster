<?php

declare(strict_types=1);

namespace App\Jobs\Net;

use App\Domain\Mail\MailboxError;
use App\Domain\Mail\MailInbox;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * A126: sends the answers of the Mail-Eingang (and point 65: documents a person sends) through the outgoing server (SMTP) of the same mailbox, with its user and
 * password. Like ImapClient it runs only while a person clicks (or opens the Posteingang), synchronously (D-020).
 */
final class SmtpSender
{
    /** "Verbindung testen": log in at the outgoing server. */
    public static function check(MailInbox $inbox): void
    {
        $transport = self::transport($inbox);
        try {
            $transport->start();
            $transport->stop();
        } catch (Throwable $error) {
            throw self::error($inbox, $error);
        }
    }

    /**
     * One e-mail through the outgoing server. Automatic ones (the answers, point 66 too) carry Auto-Submitted so no
     * machine answers them; one a person sends (point 65) does not, and gets Reply-To (A147) and its files.
     *
     * @param  array{to: string|list<string>, subject: string, text: string, html?: string, in_reply_to?: string, reply_to?: string|null, attachments?: list<array{path: string, name: string, mime: string}>, auto?: bool}  $message
     */
    public static function send(MailInbox $inbox, array $message): void
    {
        $email = (new Email)->from((string) $inbox->replyFrom())->to(...(array) $message['to'])->subject($message['subject'])->text($message['text']);
        if (($message['html'] ?? '') !== '') {
            $email->html($message['html']);
        }
        if (($message['reply_to'] ?? null) !== null && $message['reply_to'] !== '') {
            $email->replyTo($message['reply_to']);
        }
        foreach ($message['attachments'] ?? [] as $file) {
            $email->attachFromPath($file['path'], $file['name'], $file['mime']);
        }
        $headers = $email->getHeaders();
        if ($message['auto'] ?? true) {
            $headers->addTextHeader('Auto-Submitted', 'auto-replied'); // RFC 3834: no answer to this answer
            $headers->addTextHeader('X-Auto-Response-Suppress', 'All');
        }
        $inReplyTo = $message['in_reply_to'] ?? '';
        if ($inReplyTo !== '') {
            $headers->addTextHeader('In-Reply-To', $inReplyTo);
            $headers->addTextHeader('References', $inReplyTo);
        }
        try {
            self::transport($inbox)->send($email);
        } catch (Throwable $error) {
            throw self::error($inbox, $error);
        }
    }

    private static function transport(MailInbox $inbox): EsmtpTransport
    {
        $transport = new EsmtpTransport($inbox->outgoingHost(), $inbox->smtp_port, $inbox->smtp_security === 'ssl');
        $transport->setRequireTls($inbox->smtp_security === 'starttls');
        $transport->setAutoTls($inbox->smtp_security !== 'none');
        $transport->setUsername($inbox->username);
        $transport->setPassword((string) $inbox->password);

        return $transport;
    }

    private static function error(MailInbox $inbox, Throwable $error): MailboxError
    {
        $text = $error->getMessage();
        if (preg_match('/\b53[05]\b|authenticat/i', $text) === 1) {
            return new MailboxError((string) __('mail_inbox.errors.smtp_login'));
        }
        if (preg_match('/connection|resolve|timed out|refused/i', $text) === 1) {
            return new MailboxError((string) __('mail_inbox.errors.smtp_connect', ['host' => $inbox->outgoingHost(), 'port' => $inbox->smtp_port]));
        }

        return new MailboxError((string) __('mail_inbox.errors.smtp', ['message' => mb_substr(trim((string) preg_replace('/\s+/', ' ', $text)), 0, 200)]));
    }
}
