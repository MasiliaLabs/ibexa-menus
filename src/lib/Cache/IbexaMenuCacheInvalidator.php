<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Cache;

use Symfony\Component\Cache\Adapter\TagAwareAdapterInterface;

/**
 * Throws away the cached menus that a change of the package makes stale.
 *
 * @internal
 */
final readonly class IbexaMenuCacheInvalidator implements MenuCacheInvalidator
{
    public function __construct(private TagAwareAdapterInterface $pool)
    {
    }

    public function menuChanged(int $menuId): void
    {
        $this->pool->invalidateTags([MenuCacheTags::menu($menuId)]);
    }

    public function menusChanged(): void
    {
        $this->pool->invalidateTags([MenuCacheTags::ALL_MENUS]);
    }
}
