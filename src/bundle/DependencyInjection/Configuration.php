<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMenus\DependencyInjection;

use Ibexa\Bundle\Core\DependencyInjection\Configuration\SiteAccessAware;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;

/** @internal */
final class Configuration extends SiteAccessAware\Configuration
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $tree = new TreeBuilder('masilia_ibexa_menus');
        $root = $tree->getRootNode();

        $root
            ->children()
                ->booleanNode('blocks_menu_provider')
                    ->info('Gives the menus of the layout of masilia/ibexa-blocks (header, footer) from this package, when ibexa-blocks is installed')
                    ->defaultTrue()
                ->end()
            ->end();

        // What changes from one site to the next (under `system`: a siteaccess or a siteaccess group). No default in these nodes:
        // a scope that does not say a setting leaves it to the scope below (siteaccess, group, default).
        $this->generateScopeBaseNode($root)
            ->arrayNode('menu_types')
                ->info('The types of menu of the site: identifier => translation key (domain masilia_ibexa_menus) or label')
                ->useAttributeAsKey('identifier')
                ->scalarPrototype()->end()
            ->end()
            ->integerNode('cache_ttl')
                ->info('Seconds a built menu stays in the cache; Ibexa also empties it when a content of the menu changes (0: no cache, the menu is built on every request)')
                ->min(0)
            ->end();

        return $tree;
    }
}
