<?php

declare(strict_types=1);

namespace App\Domain\Mail;

use App\Domain\Log\LogEntry;
use Illuminate\Support\Facades\Cache;

/**
 * Point 66: a sender who is not allowed gets one clear answer in several languages – "this mailbox takes no e-mails,
 * yours was deleted" – and the e-mail is deleted. Without cron it goes out at the next fetch (any open page, A143).
 * A148: never to a forged sender (those are not answered at all), an automatic mail or a mailing list (MailReply::
 * wanted rules), and each address at most once a day – the mailbox must never become a spam sender itself.
 */
final class MailReject
{
    /** A148: one answer per sender in this time. */
    public const int HOURS = 24;

    public static function after(MailMessage $mail, MailInbox $inbox): bool
    {
        if (! $inbox->rejectReady() || ! MailReply::human($mail, $inbox) || $mail->authentication() === 'fail') {
            return false;
        }
        $key = 'mail-reject:'.$inbox->org_id.':'.hash('sha256', $mail->from);
        if (! Cache::add($key, true, now()->addHours(self::HOURS))) {
            return false;
        }
        $texts = __('mail_reject.texts');
        $texts = is_array($texts) ? $texts : [];
        try {
            MailReply::deliver($inbox, [
                'to' => $mail->from,
                'subject' => (string) __('mail_reject.subject'),
                'text' => self::text($texts, (string) $inbox->replyFrom()),
                'html' => self::html($texts, (string) $inbox->replyFrom()),
                'in_reply_to' => trim($mail->get('message-id')),
            ]);
        } catch (MailboxError $error) {
            LogEntry::write('general', 'warning', (string) __('mail_inbox.log.reply_failed', ['to' => $mail->from, 'message' => $error->getMessage()]), 'mail.reply', $inbox->org_id, $inbox->user_id);

            return false;
        }

        return true;
    }

    /**
     * The same as HTML: one red-framed box that cannot be misread, the languages one under the other. E-mail HTML is not
     * a page of the app (no CSP, no stylesheets), so its look is written inline here and not in a view.
     *
     * @param  array<string, string>  $texts  language => text
     */
    private static function html(array $texts, string $box): string
    {
        $rows = '';
        foreach ($texts as $language => $text) {
            $rows .= '<p style="margin:0 0 4px;font-size:12px;color:#8a8a8a;text-transform:uppercase;letter-spacing:.05em">'.e($language).'</p>'
                .'<p style="margin:0 0 18px;font-size:16px;line-height:1.5;color:#1f1f1f">'.e(str_replace(':box', $box, $text)).'</p>';
        }
        $title = e((string) __('mail_reject.subject'));

        return '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#f6f1e8;font-family:Arial,Helvetica,sans-serif">'
            .'<div style="max-width:560px;margin:0 auto;border:3px solid #c62828;border-radius:12px;background:#fff;padding:24px">'
            .'<p style="margin:0 0 20px;font-size:22px;font-weight:bold;color:#c62828">&#9940; '.$title.'</p>'.$rows
            .'<p style="margin:8px 0 0;font-size:12px;color:#8a8a8a">docHamster</p></div></body></html>';
    }

    /** @param  array<string, string>  $texts  language => text */
    private static function text(array $texts, string $box): string
    {
        $parts = [];
        foreach ($texts as $language => $text) {
            $parts[] = $language."\n".str_replace(':box', $box, $text);
        }

        return implode("\n\n", $parts)."\n\n-- \ndocHamster";
    }
}
