<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\HttpCache;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\Content\VersionInfo;
use Throwable;

/**
 * Whether the version that was just published names the content differently from the one it replaced: a menu shows the name of a content
 * (and its address comes from the name), and nothing else of it, so an edit of another field changes no menu.
 *
 * @internal
 */
final readonly class NameChangeDetector
{
    public function __construct(private ContentService $contents)
    {
    }

    public function changed(Content $published): bool
    {
        try {
            $previous = null;
            foreach ($this->contents->loadVersions($published->getContentInfo(), VersionInfo::STATUS_ARCHIVED) as $version) {
                if ($previous === null || $version->getVersionNo() > $previous->getVersionNo()) {
                    $previous = $version;
                }
            }
        } catch (Throwable) {
            // What cannot be compared is taken as changed: a purge too many costs less than a stale menu.
            return true;
        }

        // The first version has nothing before it: no menu has an item for it yet, and none is purged.
        return $previous === null || self::names($previous) !== self::names($published->getVersionInfo());
    }

    /** @return array<string, ?string> the name of the version in each of its languages */
    private static function names(VersionInfo $version): array
    {
        $names = [];
        foreach ($version->getLanguageCodes() as $language) {
            $names[$language] = $version->getName($language);
        }
        ksort($names);

        return $names;
    }
}
