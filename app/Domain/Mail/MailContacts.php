<?php

declare(strict_types=1);

namespace App\Domain\Mail;

/**
 * Point 65: the contacts of the Mail-Eingang – one per line, "Max Mustermann <max@example.com>" or the bare address.
 * Only these may be chosen when documents are sent by e-mail. Lines without a valid address are left out.
 */
final class MailContacts
{
    /** @return list<array{name: string, address: string}> in the order written, each address once */
    public static function parse(string $text): array
    {
        $contacts = [];
        $seen = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^(.*?)<\s*([^<>\s]+)\s*>\s*$/u', $line, $m) === 1) {
                $name = trim($m[1], " \t\"',;");
                $address = mb_strtolower(trim($m[2]));
            } else {
                $name = '';
                $address = mb_strtolower(trim($line, " \t<>\"',;"));
            }
            if (filter_var($address, FILTER_VALIDATE_EMAIL) === false || isset($seen[$address])) {
                continue;
            }
            $seen[$address] = true;
            $contacts[] = ['name' => $name, 'address' => $address];
        }

        return $contacts;
    }

    /** The cleaned text to store: one contact per line, "Name <address>" or the address. */
    public static function normalize(string $text): string
    {
        return implode("\n", array_map(self::line(...), self::parse($text)));
    }

    /** @param  array{name: string, address: string}  $contact */
    public static function line(array $contact): string
    {
        return $contact['name'] !== '' ? $contact['name'].' <'.$contact['address'].'>' : $contact['address'];
    }
}
