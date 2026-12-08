<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Edit;

use InvalidArgumentException;
use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;

/**
 * Changes to a tree of drafts, one at a time: what the assistant does to a menu (add, update, move, remove) is an edit of the tree it read,
 * saved whole with the version it was read at. Nothing here writes; the service checks the result as it checks any tree.
 *
 * @internal
 */
final class TreeEdit
{
    /**
     * The tree as drafts, ids kept: saving them back changes nothing.
     *
     * @param list<Item> $items
     *
     * @return list<ItemDraft>
     */
    public static function drafts(array $items): array
    {
        return array_map(static fn (Item $item): ItemDraft => new ItemDraft(
            $item->kind,
            $item->name,
            $item->url,
            $item->target,
            $item->active,
            $item->contentId,
            $item->id,
            null,
            null,
            self::drafts($item->children),
        ), $items);
    }

    /** @param list<ItemDraft> $drafts */
    public static function find(array $drafts, int $id): ?ItemDraft
    {
        foreach ($drafts as $draft) {
            if ($draft->id === $id) {
                return $draft;
            }
            $found = self::find($draft->children, $id);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Where an item is: the id of its parent (null: the top) and its index among its siblings. Null when it is not in the tree.
     *
     * @param list<ItemDraft> $drafts
     *
     * @return array{parentId: ?int, index: int}|null
     */
    public static function locate(array $drafts, int $id, ?int $parentId = null): ?array
    {
        foreach ($drafts as $index => $draft) {
            if ($draft->id === $id) {
                return ['parentId' => $parentId, 'index' => $index];
            }
            $found = self::locate($draft->children, $id, $draft->id);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * The items among which one is: those of a parent, or the top level.
     *
     * @param list<ItemDraft> $drafts
     *
     * @return list<ItemDraft>
     *
     * @throws InvalidArgumentException when the parent is not in the tree
     */
    public static function siblings(array $drafts, ?int $parentId): array
    {
        if ($parentId === null) {
            return $drafts;
        }

        $parent = self::find($drafts, $parentId);
        if ($parent === null) {
            throw new InvalidArgumentException(sprintf('There is no item %d in this menu.', $parentId));
        }

        return $parent->children;
    }

    /**
     * New items under a parent, at an index (the end when null; an index past the end means the end).
     *
     * @param list<ItemDraft> $drafts
     * @param list<ItemDraft> $new
     *
     * @return list<ItemDraft>
     *
     * @throws InvalidArgumentException when the parent is not in the tree
     */
    public static function insert(array $drafts, ?int $parentId, ?int $position, array $new): array
    {
        if ($parentId !== null) {
            self::siblings($drafts, $parentId);
        }

        return self::insertInto($drafts, $parentId, $position, $new);
    }

    /**
     * @param list<ItemDraft> $drafts
     * @param list<ItemDraft> $new
     *
     * @return list<ItemDraft>
     */
    private static function insertInto(array $drafts, ?int $parentId, ?int $position, array $new): array
    {
        if ($parentId === null) {
            return self::splice($drafts, $position, $new);
        }

        return array_map(
            static fn (ItemDraft $draft): ItemDraft => $draft->id === $parentId
                ? self::withChildren($draft, self::splice($draft->children, $position, $new))
                : self::withChildren($draft, self::insertInto($draft->children, $parentId, $position, $new)),
            $drafts,
        );
    }

    /**
     * An item and what is under it, taken out of the tree.
     *
     * @param list<ItemDraft> $drafts
     *
     * @return array{0: list<ItemDraft>, 1: ?ItemDraft} the tree without it, and it
     */
    public static function detach(array $drafts, int $id): array
    {
        $kept = [];
        $found = null;
        foreach ($drafts as $draft) {
            if ($draft->id === $id) {
                $found = $draft;
                continue;
            }
            [$children, $inside] = self::detach($draft->children, $id);
            $found ??= $inside;
            $kept[] = $inside === null ? $draft : self::withChildren($draft, $children);
        }

        return [$kept, $found];
    }

    /**
     * Items taken out. What is under one goes with it, unless `keepChildren`: it then takes the place of its parent.
     *
     * @param list<ItemDraft> $drafts
     * @param list<int>       $ids
     *
     * @return list<ItemDraft>
     */
    public static function remove(array $drafts, array $ids, bool $keepChildren = false): array
    {
        $out = [];
        foreach ($drafts as $draft) {
            $children = self::remove($draft->children, $ids, $keepChildren);
            if ($draft->id !== null && \in_array($draft->id, $ids, true)) {
                if ($keepChildren) {
                    array_push($out, ...$children);
                }
                continue;
            }
            $out[] = self::withChildren($draft, $children);
        }

        return $out;
    }

    /**
     * @param list<ItemDraft>               $drafts
     * @param callable(ItemDraft):ItemDraft $change
     *
     * @return list<ItemDraft>
     */
    public static function update(array $drafts, int $id, callable $change): array
    {
        return array_map(
            fn (ItemDraft $draft): ItemDraft => $draft->id === $id
                ? $change($draft)
                : self::withChildren($draft, self::update($draft->children, $id, $change)),
            $drafts,
        );
    }

    /** @param list<ItemDraft> $children */
    public static function withChildren(ItemDraft $draft, array $children): ItemDraft
    {
        return new ItemDraft($draft->kind, $draft->name, $draft->url, $draft->target, $draft->active, $draft->contentId, $draft->id, $draft->key, $draft->remoteId, $children);
    }

    /**
     * @param list<ItemDraft> $drafts
     * @param list<ItemDraft> $new
     *
     * @return list<ItemDraft>
     */
    private static function splice(array $drafts, ?int $position, array $new): array
    {
        $at = $position === null ? \count($drafts) : max(0, min($position, \count($drafts)));

        return [...\array_slice($drafts, 0, $at), ...$new, ...\array_slice($drafts, $at)];
    }
}
