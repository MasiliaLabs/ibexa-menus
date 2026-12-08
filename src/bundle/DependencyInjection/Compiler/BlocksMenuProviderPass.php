<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMenus\DependencyInjection\Compiler;

use Masilia\Contracts\IbexaBlocks\MenuProvider;
use Masilia\IbexaMenus\Integration\BlocksMenuProvider;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Gives the layout of ibexa-blocks the menus of this package. ibexa-blocks answers with no menu (its null provider) unless a provider is
 * set, and its own choice is made before this bundle is known: the alias is set here, once every bundle has loaded.
 *
 * @internal
 */
final class BlocksMenuProviderPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!interface_exists(MenuProvider::class) || !$container->hasDefinition(BlocksMenuProvider::class)) {
            return;
        }
        if (!$container->hasParameter('masilia_ibexa_menus.blocks_menu_provider') || $container->getParameter('masilia_ibexa_menus.blocks_menu_provider') !== true) {
            return;
        }

        $container->setAlias(MenuProvider::class, BlocksMenuProvider::class);
    }
}
