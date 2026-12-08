<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Resolver;

use Masilia\Contracts\IbexaMenus\MenuResolver;
use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\ResolvedItem;
use Masilia\Contracts\IbexaMenus\Value\ResolvedMenu;

/**
 * The menu of a site as the current visitor sees it: the language chosen, the content looked up as the visitor, and what the visitor may
 * not see left out (with the items below it).
 *
 * @internal
 */
final readonly class DefaultMenuResolver implements MenuResolver
{
    public function __construct(
        private MenuService $menus,
        private ContentLinkResolver $links,
        private ResolverContext $context,
    ) {
    }

    public function resolve(string $type, int $rootLocationId): ?ResolvedMenu
    {
        $menu = $this->menus->findMenu($type, $rootLocationId);
        if ($menu === null) {
            return null;
        }

        $tree = $this->menus->loadTree($menu->id);
        $languages = $this->context->languages();
        $links = $this->links->find($this->contentIds($tree->items), $languages, $this->context->siteAccess());

        return new ResolvedMenu($menu->id, $menu->name, $this->level($tree->items, $links, $languages));
    }

    /**
     * @param list<Item> $items
     *
     * @return list<int>
     */
    private function contentIds(array $items): array
    {
        $ids = [];
        foreach ($items as $item) {
            if ($item->kind === ItemKind::Content && $item->contentId !== null) {
                $ids[] = $item->contentId;
            }
            array_push($ids, ...$this->contentIds($item->children));
        }

        return $ids;
    }

    /**
     * @param list<Item>              $items
     * @param array<int, ContentLink> $links
     * @param list<string>            $languages
     *
     * @return list<ResolvedItem>
     */
    private function level(array $items, array $links, array $languages): array
    {
        $resolved = [];
        foreach ($items as $item) {
            $one = $this->item($item, $links, $languages);
            if ($one !== null) {
                $resolved[] = $one;
            }
        }

        return $resolved;
    }

    /**
     * @param array<int, ContentLink> $links
     * @param list<string>            $languages
     */
    private function item(Item $item, array $links, array $languages): ?ResolvedItem
    {
        $extras = ['itemId' => $item->id, 'remoteId' => $item->remoteId, 'kind' => $item->kind->value];
        $target = $item->target !== null && $item->target !== '' ? $item->target : null;

        if ($item->kind === ItemKind::Content) {
            $link = $item->contentId === null ? null : ($links[$item->contentId] ?? null);
            if ($link === null) {
                return null;
            }
            $override = $item->name->resolve($languages);
            $label = $override !== null && $override !== '' ? $override : $link->name;

            return new ResolvedItem(
                $item->id,
                $item->kind,
                'location-'.$link->locationId,
                $label,
                $item->active ? $link->uri : null,
                $target,
                $extras + ['contentId' => $link->contentId, 'locationId' => $link->locationId, 'locationRemoteId' => $link->locationRemoteId, 'locationPath' => $link->locationPath],
                $this->level($item->children, $links, $languages),
            );
        }

        $label = $item->name->resolve($languages);
        if ($label === null || $label === '') {
            return null;
        }
        $children = $this->level($item->children, $links, $languages);

        if ($item->kind === ItemKind::Container) {
            // A group with nothing to show below it is not shown.
            return $children === [] ? null : new ResolvedItem($item->id, $item->kind, $label, $label, null, $target, $extras, $children);
        }

        $uri = $item->active ? $item->url->resolve($languages) : null;

        return new ResolvedItem($item->id, $item->kind, $label, $label, $uri !== '' ? $uri : null, $target, $extras, $children);
    }
}
