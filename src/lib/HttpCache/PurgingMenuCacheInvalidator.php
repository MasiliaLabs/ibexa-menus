<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\HttpCache;

use Ibexa\Contracts\HttpCache\PurgeClient\PurgeClientInterface;
use Masilia\IbexaMenus\Cache\MenuCacheInvalidator;
use Masilia\IbexaMenus\Cache\MenuCacheTags;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Throws the pages that show a menu out of the HTTP cache when the menu is thrown out of the cache pool. A proxy that does not answer
 * is logged and goes on: the menu is saved, and the pages are fresh again when they expire.
 *
 * @internal
 */
final readonly class PurgingMenuCacheInvalidator implements MenuCacheInvalidator
{
    public function __construct(
        private MenuCacheInvalidator $inner,
        private PurgeClientInterface $purgeClient,
        private LoggerInterface $logger,
    ) {
    }

    public function menuChanged(int $menuId): void
    {
        $this->inner->menuChanged($menuId);
        $this->purge([MenuCacheTags::menu($menuId)]);
    }

    public function menusChanged(): void
    {
        $this->inner->menusChanged();
        $this->purge([MenuCacheTags::ALL_MENUS]);
    }

    /** @param list<string> $tags */
    private function purge(array $tags): void
    {
        try {
            $this->purgeClient->purge($tags);
        } catch (Throwable $e) {
            $this->logger->error('The pages that show a menu could not be purged from the HTTP cache ({tags}): {message}', ['tags' => implode(', ', $tags), 'message' => $e->getMessage(), 'exception' => $e]);
        }
    }
}
