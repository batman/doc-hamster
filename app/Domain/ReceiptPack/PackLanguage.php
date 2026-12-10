<?php

declare(strict_types=1);

namespace App\Domain\ReceiptPack;

use App\Domain\Auth\User;
use App\Domain\Org\Membership;
use App\Domain\Org\OrgRole;
use App\Domain\Org\Role;
use App\Domain\Org\RoleRight;

/**
 * Point 73 (F33 "je Person"): the language a receipt pack is built in. By default the one of the people it is for –
 * the active persons whose role may see receipt packs (the tax advisor), the language most of them use; without such
 * a person the creator's own.
 */
final class PackLanguage
{
    public static function default(string $orgId, string $own): string
    {
        $counts = [];
        $memberships = Membership::query()->with(['user', 'orgRole'])->where('org_id', $orgId)->whereNull('revoked_at')
            ->where('role', Role::Member->value)->get();
        foreach ($memberships as $membership) {
            $role = $membership->orgRole;
            $user = $membership->user;
            if (! $role instanceof OrgRole || ! $role->has(RoleRight::Packs) || ! $user instanceof User || $membership->isPaused()) {
                continue;
            }
            $counts[$user->locale] = ($counts[$user->locale] ?? 0) + 1;
        }

        return self::pick($counts, $own);
    }

    /**
     * The most used supported language; a tie or none = the creator's own.
     *
     * @param  array<string, int>  $counts
     */
    public static function pick(array $counts, string $own): string
    {
        $counts = array_intersect_key($counts, array_flip(User::LOCALES));
        if ($counts === []) {
            return self::valid($own);
        }
        $top = array_keys($counts, max($counts), true);
        sort($top);

        return in_array($own, $top, true) ? $own : (string) $top[0];
    }

    public static function valid(string $locale): string
    {
        return in_array($locale, User::LOCALES, true) ? $locale : 'de';
    }
}
