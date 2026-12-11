<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Scope;

/**
 * What a scope names: every site, a site (a siteaccess group whose front siteaccesses share one root), or one siteaccess of a site.
 *
 * @internal
 */
enum ScopeKind: string
{
    case All = 'all';
    case Site = 'site';
    case Siteaccess = 'siteaccess';
}
