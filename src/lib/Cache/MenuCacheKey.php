<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Cache;

/**
 * The key under which a resolved menu is kept. Two visitors share a key only when they would get the same menu: same type and site, same
 * siteaccess (it is in the addresses), same languages, and either both anonymous or the same user (what a user may read is not what
 * another may).
 *
 * @internal
 */
final class MenuCacheKey
{
    /** @param list<string> $languages */
    public static function for(string $type, int $rootLocationId, ?string $siteAccess, array $languages, ?int $userId): string
    {
        return sprintf(
            'masilia-menus-%s-%d-%s-%s-%s',
            self::safe($type),
            $rootLocationId,
            self::safe($siteAccess ?? ''),
            md5(implode(',', $languages)),
            $userId === null ? 'anon' : 'u'.$userId,
        );
    }

    /**
     * The key of the menu of the current siteaccess: the siteaccess says which menu it is (the root is not part of it).
     *
     * @param list<string> $languages
     */
    public static function forCurrent(string $type, ?string $siteAccess, array $languages, ?int $userId): string
    {
        return sprintf(
            'masilia-menus-current-%s-%s-%s-%s',
            self::safe($type),
            self::safe($siteAccess ?? ''),
            md5(implode(',', $languages)),
            $userId === null ? 'anon' : 'u'.$userId,
        );
    }

    /** A key does not hold {}()/\@: and the type or the siteaccess is the name that somebody typed. */
    private static function safe(string $text): string
    {
        return preg_replace('/[^A-Za-z0-9_.-]/', '_', $text) ?? '';
    }
}
