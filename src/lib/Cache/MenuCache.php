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
        return $this->kept(
            MenuCacheKey::for($type, $rootLocationId, $this->context->siteAccess(), $this->context->languages(), $this->context->userId()),
            fn (): ?ResolvedMenu => $this->inner->resolve($type, $rootLocationId),
        );
    }

    public function resolveCurrent(string $type): ?ResolvedMenu
    {
        return $this->kept(
            MenuCacheKey::forCurrent($type, $this->context->siteAccess(), $this->context->languages(), $this->context->userId()),
            fn (): ?ResolvedMenu => $this->inner->resolveCurrent($type),
        );
    }

    /** @param callable(): ?ResolvedMenu $resolve */
    private function kept(string $key, callable $resolve): ?ResolvedMenu
    {
        $ttl = $this->context->cacheTtl();
        if ($ttl <= 0) {
            return $resolve();
        }

        $item = $this->pool->getItem($key);
        if ($item->isHit()) {
            $cached = $item->get();
            if (\is_array($cached) && \array_key_exists('menu', $cached) && ($cached['menu'] === null || $cached['menu'] instanceof ResolvedMenu)) {
                return $cached['menu'];
            }
        }

        $menu = $resolve();

        // The answer is wrapped, so that "this site has no menu" is an answer too and not a miss.
        $item->set(['menu' => $menu]);
        $item->expiresAfter($ttl);
        $item->tag($this->tags->forMenu($menu));
        $this->pool->save($item);

        return $menu;
    }
}
