<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Cache;

use Masilia\Contracts\IbexaMenus\MenuResolver;
use Masilia\Contracts\IbexaMenus\Value\ResolvedMenu;
use Masilia\IbexaMenus\Resolver\ResolverContext;
use Symfony\Component\Cache\Adapter\TagAwareAdapterInterface;

/**
 * Keeps what the resolver answers, per visitor kind (see {@see MenuCacheKey}), until the menu or one of its contents changes.
 *
 * @internal
 */
final readonly class MenuCache implements MenuResolver
{
    public function __construct(
        private MenuResolver $inner,
        private TagAwareAdapterInterface $pool,
        private ResolverContext $context,
        private MenuCacheTags $tags,
    ) {
    }

    public function resolve(string $type, int $rootLocationId): ?ResolvedMenu
    {
        $ttl = $this->context->cacheTtl();
        if ($ttl <= 0) {
            return $this->inner->resolve($type, $rootLocationId);
        }

        $key = MenuCacheKey::for($type, $rootLocationId, $this->context->siteAccess(), $this->context->languages(), $this->context->userId());
        $item = $this->pool->getItem($key);
        if ($item->isHit()) {
            $cached = $item->get();
            if (\is_array($cached) && \array_key_exists('menu', $cached) && ($cached['menu'] === null || $cached['menu'] instanceof ResolvedMenu)) {
                return $cached['menu'];
            }
        }

        $menu = $this->inner->resolve($type, $rootLocationId);

        // The answer is wrapped, so that "this site has no menu" is an answer too and not a miss.
        $item->set(['menu' => $menu]);
        $item->expiresAfter($ttl);
        $item->tag($this->tags->forMenu($menu));
        $this->pool->save($item);

        return $menu;
    }
}
