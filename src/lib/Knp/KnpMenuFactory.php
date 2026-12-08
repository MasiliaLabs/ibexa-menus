<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Knp;

use Knp\Menu\FactoryInterface;
use Knp\Menu\ItemInterface;
use Masilia\Contracts\IbexaMenus\Value\ResolvedItem;
use Masilia\Contracts\IbexaMenus\Value\ResolvedMenu;

/**
 * A resolved menu as the KnpMenu tree that the themes of the sites read: `name`, `label`, `uri`, `children`, `hasChildren`, the extras of a
 * content (`contentId`, `locationId`, `locationRemoteId`), and the target of a link as an attribute of the link.
 *
 * @internal
 */
final readonly class KnpMenuFactory
{
    /** What the cache needs to know about a location, and a template does not. */
    private const array INTERNAL_EXTRAS = ['locationPath'];

    public function __construct(private FactoryInterface $factory)
    {
    }

    public function create(ResolvedMenu $menu): ItemInterface
    {
        $root = new MenuLink($menu->name, $this->factory, 'root');
        $root->setExtra('translation_domain', 'menu');
        $root->setExtra('menuId', $menu->menuId);

        foreach ($menu->items as $item) {
            $this->append($root, $item);
        }

        return $root;
    }

    private function append(ItemInterface $parent, ResolvedItem $item): void
    {
        $link = new MenuLink($item->name, $this->factory, 'item-'.$item->id);
        $link->setLabel($item->label);
        if ($item->uri !== null) {
            $link->setUri($item->uri);
        }
        if ($item->target !== null) {
            $link->setLinkAttribute('target', $item->target);
        }
        foreach ($item->extras as $key => $value) {
            if (!\in_array($key, self::INTERNAL_EXTRAS, true)) {
                $link->setExtra($key, $value);
            }
        }

        $parent->addChild($link);
        foreach ($item->children as $child) {
            $this->append($link, $child);
        }
    }
}
