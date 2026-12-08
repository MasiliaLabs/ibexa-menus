<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMenus;

use Masilia\Contracts\IbexaMenus\Value\ResolvedMenu;

/** The menu of a site as the current visitor may see it, in the language of the current siteaccess. */
interface MenuResolver
{
    /** @return ?ResolvedMenu null when the site has no menu of this type */
    public function resolve(string $type, int $rootLocationId): ?ResolvedMenu;
}
