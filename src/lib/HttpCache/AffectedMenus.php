<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\HttpCache;

/**
 * Which menus a change of the repository can change.
 *
 * @internal
 */
interface AffectedMenus
{
    /**
     * @param list<int> $contentIds
     *
     * @return list<int> the menus that have an item for one of these contents
     */
    public function byContent(array $contentIds): array;

    /**
     * @param list<int> $locationIds the locations of the path of a location that changed (it, its parents)
     *
     * @return list<int> the menus of the sites that these locations are in: a menu is for the root of a site, and shows the contents of it
     */
    public function bySiteRoot(array $locationIds): array;
}
