<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Integration;

use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Masilia\Contracts\IbexaBlocks\CurrentPageMenuProvider;
use Masilia\Contracts\IbexaMenus\MenuResolver;
use Masilia\IbexaMenus\Knp\KnpMenuFactory;
use Masilia\IbexaMenus\Knp\LocationPath;

/**
 * The menus of the layout of ibexa-blocks (header, footer…), from the siteaccess that serves the request: the menu of the type that fits it
 * best (its siteaccess, its site, every site), as the KnpMenu tree that the themes print, with the page that is shown and the items above it
 * marked (`current`, and the extra `inTrail`).
 *
 * @internal
 */
final readonly class BlocksCurrentPageMenuProvider implements CurrentPageMenuProvider
{
    public function __construct(
        private MenuResolver $resolver,
        private KnpMenuFactory $factory,
        private LocationPath $path,
    ) {
    }

    public function menuFor(string $type, ?Location $current, ?string $currentUri = null): mixed
    {
        $menu = $this->resolver->resolveCurrent($type);

        return $menu === null ? null : $this->factory->create($menu, $this->path->of($current), $currentUri);
    }

    /** For a caller that still gives the root of a site: the menu of that site, with no page marked. */
    public function menu(string $type, int $rootLocationId): mixed
    {
        $menu = $this->resolver->resolve($type, $rootLocationId);

        return $menu === null ? null : $this->factory->create($menu);
    }
}
