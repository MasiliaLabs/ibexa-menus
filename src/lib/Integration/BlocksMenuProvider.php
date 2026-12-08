<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Integration;

use Masilia\Contracts\IbexaBlocks\MenuProvider;
use Masilia\Contracts\IbexaMenus\MenuResolver;
use Masilia\IbexaMenus\Knp\KnpMenuFactory;

/**
 * The menus of the layout of ibexa-blocks (header, footer…): the menu of a type for the root of the site, as the KnpMenu tree that the
 * themes print.
 *
 * @internal
 */
final readonly class BlocksMenuProvider implements MenuProvider
{
    public function __construct(
        private MenuResolver $resolver,
        private KnpMenuFactory $factory,
    ) {
    }

    public function menu(string $type, int $rootLocationId): mixed
    {
        $menu = $this->resolver->resolve($type, $rootLocationId);

        return $menu === null ? null : $this->factory->create($menu);
    }
}
