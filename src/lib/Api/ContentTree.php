<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Api;

use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Exceptions\UnauthorizedException;

/**
 * The content of a site as the menu editor walks it, one location at a time, as the current user.
 *
 * @internal
 */
interface ContentTree
{
    /** Where the tree of a menu starts: the root of its site, or the root of the content when the menu is for every site. */
    public function startLocation(?int $rootLocationId): int;

    /**
     * @throws NotFoundException     when the location does not exist
     * @throws UnauthorizedException when the user cannot read it
     */
    public function page(int $locationId, int $offset, int $limit): ContentTreePage;
}
