<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\History;

use JsonException;
use LogicException;
use Masilia\Contracts\IbexaMenus\Value\Item;

/**
 * The tree of a revision as JSON: what is written when a menu is saved, and what is read when one is restored. Every item has its id, remote
 * id, kind, texts by language, target, active flag and content id, and its children.
 *
 * @internal
 */
final class RevisionTree
{
    /** @param list<Item> $items */
    public static function encode(array $items): string
    {
        return json_encode(self::nodes($items), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param list<Item> $items
     *
     * @return list<array<string, mixed>>
     */
    private static function nodes(array $items): array
    {
        return array_map(static fn (Item $item): array => [
            'id' => $item->id,
            'remoteId' => $item->remoteId,
            'kind' => $item->kind->value,
            // In the order they are stored: a restore gives the texts back as they were.
            'name' => $item->name->toArray(),
            'url' => $item->url->toArray(),
            'target' => $item->target,
            'active' => $item->active,
            'contentId' => $item->contentId,
            'children' => self::nodes($item->children),
        ], $items);
    }

    /**
     * Every item of a tree by its id: where it is (its parent), what it is and says. What decides whether an item changed, moved or is new.
     *
     * @param list<Item> $items
     *
     * @return array<int, array{parent: ?int, position: int, content: string}>
     */
    public static function index(array $items, ?int $parent = null): array
    {
        $index = [];
        foreach ($items as $position => $item) {
            $index[$item->id] = [
                'parent' => $parent,
                'position' => $position,
                'content' => self::fingerprint($item),
            ];
            $index += self::index($item->children, $item->id);
        }

        return $index;
    }

    /** What an item says, without where it is. */
    private static function fingerprint(Item $item): string
    {
        $name = $item->name->toArray();
        $url = $item->url->toArray();
        ksort($name);
        ksort($url);

        try {
            return json_encode([$item->kind->value, $name, $url, $item->target, $item->active, $item->contentId], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
        } catch (JsonException $e) {
            throw new LogicException('An item cannot be written as JSON.', 0, $e);
        }
    }
}
