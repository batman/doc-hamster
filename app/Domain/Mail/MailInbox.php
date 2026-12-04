<?php

declare(strict_types=1);

namespace App\Domain\Mail;

use App\Domain\Auth\User;
use App\Domain\Org\BelongsToOrg;
use App\Domain\Org\CurrentOrg;
use App\Domain\Org\Membership;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Point 48: the Mail-Eingang of one organisation (F26 a) – the IMAP mailbox, what becomes a document and who may send.
 * The password is kept encrypted (D-007) and never shown again.
 *
 * @property string $id
 * @property string $org_id
 * @property string|null $user_id who set it up: documents of senders without an account here are theirs
 * @property bool $enabled
 * @property string $host
 * @property int $port
 * @property string $security ssl|starttls|none
 * @property string $username
 * @property string|null $password encrypted
 * @property string $with_attachments attachments|mail|both
 * @property string $without_attachments mail|skip
 * @property string|null $senders one address per line, or @domain for all addresses of a domain (A125)
 * @property bool $reply_enabled A126: answer allowed senders
 * @property string|null $reply_text
 * @property string $smtp_host the outgoing server of the same mailbox (same user and password)
 * @property int $smtp_port
 * @property string $smtp_security ssl|starttls|none
 * @property string $after_fetch move|delete (A127: what happens to a taken mail in the mailbox)
 * @property string|null $contacts point 65: "Name <address>" per line – who documents may be sent to
 * @property string|null $reply_to A147: where answers to sent e-mails go (empty: the sending person's own address)
 * @property string|null $footer_text A149: the text under every sent e-mail ({Antworten an}, {Postfach} filled in)
 * @property bool $reject_reply point 66: a rejected sender gets an answer (and the e-mail is deleted)
 * @property Carbon|null $last_fetch_at
 * @property Carbon|null $last_success_at
 * @property string|null $last_error
 */
final class MailInbox extends Model
{
    use BelongsToOrg;
    use HasUlids;

    public const array SECURITY = ['ssl', 'starttls', 'none'];

    public const array WITH = ['attachments', 'mail', 'both'];

    public const array WITHOUT = ['mail', 'skip'];

    public const array AFTER = ['move', 'delete'];

    /** A124: opening the Posteingang fetches the mailbox by itself, at most this often. */
    public const int AUTO_MINUTES = 5;

    protected $fillable = ['org_id', 'user_id', 'enabled', 'host', 'port', 'security', 'username', 'password', 'with_attachments',
        'without_attachments', 'senders', 'reply_enabled', 'reply_text', 'smtp_host', 'smtp_port', 'smtp_security', 'after_fetch', 'contacts', 'reply_to', 'footer_text', 'reject_reply', 'last_fetch_at', 'last_success_at', 'last_error'];

    /** A149: the words docHamster fills in in the text under a sent e-mail. */
    public const string REPLY_TAG = '{Antworten an}';

    public const string BOX_TAG = '{Postfach}';

    protected $hidden = ['password'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'port' => 'integer',
            'reply_enabled' => 'boolean',
            'reject_reply' => 'boolean',
            'smtp_port' => 'integer',
            'password' => 'encrypted',
            'last_fetch_at' => 'datetime',
            'last_success_at' => 'datetime',
        ];
    }

    /**
     * This organisation's mailbox (a fresh, unsaved one before it was set up). Read once per request – the layout, the
     * pick bar and the page all ask (point 65); saving or deleting forgets it.
     */
    public static function current(): self
    {
        $request = request();
        $key = 'mail-inbox.'.app(CurrentOrg::class)->id();
        $inbox = $request->attributes->get($key);
        if (! $inbox instanceof self) {
            $inbox = self::query()->first() ?? new self(['org_id' => app(CurrentOrg::class)->id(), 'enabled' => false, 'host' => '', 'port' => 993, 'security' => 'ssl', 'username' => '',
                'with_attachments' => 'attachments', 'without_attachments' => 'mail', 'reply_enabled' => false, 'smtp_host' => '', 'smtp_port' => 465, 'smtp_security' => 'ssl', 'after_fetch' => 'move', 'reject_reply' => true]);
            $request->attributes->set($key, $inbox);
        }

        return $inbox;
    }

    protected static function booted(): void
    {
        $forget = static fn (self $inbox) => request()->attributes->remove('mail-inbox.'.$inbox->org_id);
        self::saved($forget);
        self::deleted($forget);
    }

    /** Point 65: whether this org can mail documents (the layout and the pick bar). */
    public static function canSend(): bool
    {
        return self::current()->sendReady();
    }

    /** A150: the outgoing server – the one entered, else the mailbox's own server (with Plesk & Co. it is the same). */
    public function outgoingHost(): string
    {
        return $this->smtp_host !== '' ? $this->smtp_host : $this->host;
    }

    public function ready(): bool
    {
        return $this->exists && $this->enabled && $this->host !== '' && $this->username !== '' && (string) $this->password !== '';
    }

    /** A126: the answer goes out – switched on, outgoing server set, and the mailbox user is an address to send from. */
    public function replyReady(): bool
    {
        return $this->ready() && $this->reply_enabled && $this->outgoingHost() !== '' && $this->replyFrom() !== null;
    }

    /** Point 65: e-mails can go out – the outgoing server, user and password are there, and the user is an address. */
    public function sendReady(): bool
    {
        return $this->exists && $this->outgoingHost() !== '' && $this->username !== '' && (string) $this->password !== '' && $this->replyFrom() !== null;
    }

    /** Point 66: a rejected sender is answered – switched on and e-mails can go out. */
    public function rejectReady(): bool
    {
        return $this->ready() && $this->reject_reply && $this->sendReady();
    }

    /** @return list<array{name: string, address: string}> */
    public function contactList(): array
    {
        return MailContacts::parse((string) $this->contacts);
    }

    /** A147: where answers go – the address set here, else the own address of the person sending (A144), else none. */
    public function replyTo(?string $ownAddress): ?string
    {
        foreach ([$this->reply_to, $ownAddress] as $address) {
            $address = mb_strtolower(trim((string) $address));
            if ($address !== '' && filter_var($address, FILTER_VALIDATE_EMAIL) !== false) {
                return $address;
            }
        }

        return null;
    }

    /** A149: the text under a sent e-mail, with the addresses filled in; without an address for answers its sentence goes. */
    public function footer(?string $replyTo): string
    {
        $text = trim((string) $this->footer_text) !== '' ? trim((string) $this->footer_text) : (string) __('mail_send.footer_default');
        if ($replyTo === null) {
            // Without an address to answer to, the sentence naming it goes; a line left empty by that goes too (A151).
            $lines = [];
            foreach (explode("\n", $text) as $line) {
                if (str_contains($line, self::REPLY_TAG)) {
                    $line = trim((string) preg_replace('/[^.!?\n]*'.preg_quote(self::REPLY_TAG, '/').'[^.!?\n]*[.!?]?/u', '', $line));
                    if ($line === '') {
                        continue;
                    }
                }
                $lines[] = $line;
            }
            $text = trim(implode("\n", $lines));
        }

        return str_replace([self::REPLY_TAG, self::BOX_TAG], [(string) $replyTo, (string) $this->replyFrom()], $text);
    }

    /** The address the answer comes from: the mailbox user, when it is an address. */
    public function replyFrom(): ?string
    {
        $user = mb_strtolower(trim($this->username));

        return filter_var($user, FILTER_VALIDATE_EMAIL) !== false ? $user : null;
    }

    /** A124/A128: due for the automatic fetch – when the Posteingang opens, and by cron. */
    public function due(): bool
    {
        return $this->ready() && ($this->last_fetch_at === null || $this->last_fetch_at->lt(now()->subMinutes(self::AUTO_MINUTES)));
    }

    /**
     * The entry of $allowed that lets this sender in: the address itself, else its domain (A125: "@example.com").
     *
     * @param  array<string, string|null>  $allowed
     */
    public static function match(array $allowed, string $from): ?string
    {
        if ($from === '') {
            return null;
        }
        if (array_key_exists($from, $allowed)) {
            return $from;
        }
        $domain = strrchr($from, '@');

        return $domain !== false && array_key_exists($domain, $allowed) ? $domain : null;
    }

    /** @return list<string> the addresses (and @domains) entered by hand, lower case */
    public function senderList(): array
    {
        return self::addresses((string) $this->senders);
    }

    /**
     * F27 a: the people of this organisation may always send; besides them the list entered by hand.
     *
     * @return array<string, string|null> address (lower case) => user id (null: entered by hand, no account)
     */
    public function allowed(): array
    {
        $allowed = array_fill_keys($this->senderList(), null);
        $members = Membership::query()->where('org_id', $this->org_id)->whereNull('paused_at')->pluck('user_id')->all();
        foreach (User::query()->whereIn('id', $members)->whereNotNull('email')->get(['id', 'email']) as $user) {
            $allowed[mb_strtolower(trim((string) $user->email))] = (string) $user->id;
        }

        return $allowed;
    }

    /** @return list<string> the valid addresses and @domains (also written *@domain) in a text – one per line, or separated by commas, semicolons or spaces */
    public static function addresses(string $text): array
    {
        $found = [];
        foreach (preg_split('/[\s,;]+/', mb_strtolower($text)) ?: [] as $address) {
            $address = trim($address, " \t<>\"'");
            if (str_starts_with($address, '*@')) {
                $address = substr($address, 1);
            }
            $valid = str_starts_with($address, '@')
                ? filter_var('x'.$address, FILTER_VALIDATE_EMAIL) !== false && str_contains($address, '.')
                : filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
            if ($address !== '' && $valid && ! in_array($address, $found, true)) {
                $found[] = $address;
            }
        }

        return $found;
    }
}
