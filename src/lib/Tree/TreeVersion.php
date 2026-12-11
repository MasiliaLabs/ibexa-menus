<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tree;

use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\Menu;

/**
 * What a menu is, in one string: whoever saves says the version it read, and a save over another version is refused.
 *
 * @internal
 */
final class TreeVersion
{
    /** @param list<Item> $items the first level */
    public static function of(Menu $menu, array $items): string
    {
        return sha1(json_encode([
            'menu' => [$menu->name, $menu->type, $menu->rootLocationId, $menu->scope],
            'items' => self::items($items),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * @param list<Item> $items
     *
     * @return list<array<string, mixed>>
     */
    private static function items(array $items): array
    {
        return array_map(static function (Item $item): array {
            $name = $item->name->toArray();
            $url = $item->url->toArray();
            ksort($name);
            ksort($url);

            return [
                'id' => $item->id,
                'kind' => $item->kind->value,
                'name' => $name,
                'url' => $url,
                'target' => $item->target,
                'active' => $item->active,
                'content' => $item->contentId,
                'children' => self::items($item->children),
            ];
        }, $items);
    }
}
