<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Knp;

use Knp\Menu\FactoryInterface;
use Knp\Menu\ItemInterface;
use Masilia\Contracts\IbexaMenus\Value\ResolvedItem;
use Masilia\Contracts\IbexaMenus\Value\ResolvedMenu;

/**
 * A resolved menu as the KnpMenu tree that the themes of the sites read: `name`, `label`, `uri`, `children`, `hasChildren`, the extras of a
 * content (`contentId`, `locationId`, `locationRemoteId`), and the target of a link as an attribute of the link. Given the path of the page that
 * is shown, it also marks where that page is: the item of the page is `current`, and the items of the pages above it, and the menu items
 * above that item, have the extra `inTrail` (what a theme needs to open a section or to highlight the part of the site that is shown).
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

    /** @param list<int> $locationPath the ids of the locations from the root down to the page that is shown (empty: no page is marked) */
    public function create(ResolvedMenu $menu, array $locationPath = []): ItemInterface
    {
        $root = new MenuLink($menu->name, $this->factory, 'root');
        $root->setExtra('translation_domain', 'menu');
        $root->setExtra('menuId', $menu->menuId);

        foreach ($menu->items as $item) {
            $this->append($root, $item);
        }
        if ($locationPath !== []) {
            $this->markTrail($root, $locationPath);
        }

        return $root;
    }

    /**
     * The first item of the page that is shown is the current one (a page that is twice in a menu is current once: `isCurrent` is one thing).
     *
     * @param list<int> $path
     */
    private function markTrail(ItemInterface $root, array $path): void
    {
        $current = end($path);
        $above = \array_slice($path, 0, -1);
        $found = false;

        // Returns whether the item holds the current item (or is it): the items above it are in the trail.
        $walk = function (ItemInterface $item) use (&$walk, &$found, $current, $above): bool {
            $holdsCurrent = false;
            foreach ($item->getChildren() as $child) {
                $holdsCurrent = $walk($child) || $holdsCurrent;
            }

            $location = $item->getExtra('locationId');
            $isCurrent = \is_int($location) && $location === $current && !$found;
            if ($isCurrent) {
                $found = true;
                $item->setCurrent(true);
            }
            $holdsCurrent = $holdsCurrent || $isCurrent;

            if ($item->getParent() instanceof ItemInterface && ($holdsCurrent || (\is_int($location) && \in_array($location, $above, true)))) {
                $item->setExtra('inTrail', true);
            }

            return $holdsCurrent;
        };
        $walk($root);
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
