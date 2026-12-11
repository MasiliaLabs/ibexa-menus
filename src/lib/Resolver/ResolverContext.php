<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Resolver;

/**
 * Who the menu is resolved for: the languages and the siteaccess of the current request.
 *
 * @internal
 */
interface ResolverContext
{
    /** @return list<string> by priority */
    public function languages(): array;

    public function siteAccess(): ?string;

    /** @return ?int the root location of the tree of the current siteaccess */
    public function rootLocationId(): ?int;

    /** @return ?int the id of the user who looks, null for the anonymous visitor (who all see the same menu) */
    public function userId(): ?int;

    /** @return int seconds that a resolved menu is kept */
    public function cacheTtl(): int;
}
