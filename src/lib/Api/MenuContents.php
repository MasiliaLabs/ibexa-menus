<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Api;

/**
 * Which pages a menu already has (the content tree of the editor marks them).
 *
 * @internal
 */
interface MenuContents
{
    /**
     * @param list<int> $contentIds
     *
     * @return list<int> the ones that have an item in the menu
     */
    public function inMenu(int $menuId, array $contentIds): array;
}
