<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Knp;

use Knp\Menu\FactoryInterface;
use Knp\Menu\ItemInterface;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\ResolvedItem;
use Masilia\Contracts\IbexaMenus\Value\ResolvedMenu;

/**
 * A resolved menu as the KnpMenu tree that the themes of the sites read: `name`, `label`, `uri`, `children`, `hasChildren`, the extras of a
 * content (`contentId`, `locationId`, `locationRemoteId`), and the target of a link as an attribute of the link. Given the path of the page that
 * is shown (and, for the links, its address), it also marks where that page is: the item of the page is `current`, and the items of the pages above it, and the menu items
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

    /**
     * @param list<int>   $locationPath the ids of the locations from the root down to the page that is shown (empty: no page is marked)
     * @param string|null $currentUri   the address of the page that is shown: a link that is this address is the current item when no page item is
     */
    public function create(ResolvedMenu $menu, array $locationPath = [], ?string $currentUri = null): ItemInterface
    {
        $root = new MenuLink($menu->name, $this->factory, 'root');
        $root->setExtra('translation_domain', 'menu');
        $root->setExtra('menuId', $menu->menuId);

        foreach ($menu->items as $item) {
            $this->append($root, $item);
        }
        $address = self::localPath($currentUri);
        if ($locationPath !== [] || $address !== null) {
            $this->markTrail($root, $locationPath, $address);
        }

        return $root;
    }

    /**
     * The item of the page that is shown is the current one (a page that is twice in a menu is current once: `isCurrent` is one thing). The
     * item of the page wins: only when the menu has none, the first link whose address is the one of the page is the current item.
     *
     * @param list<int>   $path    the locations from the root down to the page
     * @param string|null $address the local path of the page (see localPath())
     */
    private function markTrail(ItemInterface $root, array $path, ?string $address): void
    {
        $current = $path === [] ? null : end($path);
        $above = \array_slice($path, 0, -1);

        $byPage = static fn (ItemInterface $item): bool => $current !== null && $item->getExtra('locationId') === $current;
        $byAddress = static fn (ItemInterface $item): bool => $address !== null && $item->getExtra('kind') === ItemKind::Link->value && self::localPath($item->getUri()) === $address;

        if ($this->mark($root, $byPage) || $this->mark($root, $byAddress)) {
            return;
        }

        // The page is not in the menu: it belongs under its nearest page above that is, and only an item with children can hold it.
        foreach (array_reverse($above) as $location) {
            $holder = $this->find($root, static fn (ItemInterface $item): bool => $item->getExtra('locationId') === $location && $item->hasChildren());
            if ($holder instanceof ItemInterface) {
                for ($item = $holder; $item->getParent() instanceof ItemInterface; $item = $item->getParent()) {
                    $item->setExtra('inTrail', true);
                }

                return;
            }
        }
    }

    /**
     * Marks the first item that `$is` the page as current, and the items above it in the menu as in the trail: the trail is the branch of the
     * menu tree, not the pages above the page on the site (a "Home" item with no children is never in the trail of another page).
     *
     * @param callable(ItemInterface): bool $is
     *
     * @return bool whether an item was found
     */
    private function mark(ItemInterface $root, callable $is): bool
    {
        $item = $this->find($root, $is);
        if (!$item instanceof ItemInterface) {
            return false;
        }

        $item->setCurrent(true);
        $item->setExtra('inTrail', true);
        for ($parent = $item->getParent(); $parent?->getParent() instanceof ItemInterface; $parent = $parent->getParent()) {
            $parent->setExtra('inTrail', true);
        }

        return true;
    }

    /** @param callable(ItemInterface): bool $is */
    private function find(ItemInterface $item, callable $is): ?ItemInterface
    {
        foreach ($item->getChildren() as $child) {
            if ($is($child)) {
                return $child;
            }
            $inside = $this->find($child, $is);
            if ($inside instanceof ItemInterface) {
                return $inside;
            }
        }

        return null;
    }

    /**
     * The path of an address that is on this site, as two addresses of one page are written alike: no query, no fragment, no closing slash. An
     * address that starts with a host (or a scheme) is another site's, whatever its path, and has none.
     */
    private static function localPath(?string $uri): ?string
    {
        if ($uri === null || $uri === '' || $uri[0] !== '/' || str_starts_with($uri, '//')) {
            return null;
        }
        $path = parse_url($uri, PHP_URL_PATH);
        if (!\is_string($path) || $path === '') {
            return null;
        }

        return $path === '/' ? '/' : rtrim($path, '/');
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
