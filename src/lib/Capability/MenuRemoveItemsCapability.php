<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Capability;

use InvalidArgumentException;
use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\MenuTree;
use Masilia\Contracts\IbexaMenus\Value\SaveResult;
use Masilia\IbexaMenus\Edit\TreeEdit;

/** @internal */
final class MenuRemoveItemsCapability extends AbstractMenuWriteCapability
{
    public function name(): string
    {
        return 'menu.remove_items';
    }

    public function summary(): string
    {
        return 'Remove items from a menu (the pages they point at are not touched).';
    }

    public function description(): string
    {
        return 'Removes items from a menu (item_ids from menu.tree). What is under a removed item is removed with it, unless keep_children '
            .'is true: the children then take the place of the removed item. Only the menu items go: a page that an item pointed at stays '
            .'on the site. This cannot be undone; to hide an item for a while, use menu.update_item with active false.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['menu_id', 'item_ids'],
            'properties' => [
                'menu_id' => self::menuIdProperty(),
                'item_ids' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 100, 'items' => ['type' => 'integer', 'minimum' => 1]],
                'keep_children' => ['type' => 'boolean', 'description' => 'true: the children of a removed item stay, in its place (default false)'],
            ],
        ];
    }

    public function risk(): Risk
    {
        return Risk::DESTRUCTIVE;
    }

    public function examples(): array
    {
        return [['description' => 'Remove two items', 'arguments' => ['menu_id' => 1, 'item_ids' => [30, 31]]]];
    }

    protected function notes(): array
    {
        return ['The pages that the items pointed at are not touched.'];
    }

    protected function edit(array $tree, array $arguments, array $languages): array
    {
        $ids = $this->ids($arguments);
        foreach ($ids as $id) {
            if (TreeEdit::find($tree, $id) === null) {
                throw new InvalidArgumentException(sprintf('There is no item %d in this menu (menu.tree gives the ids).', $id));
            }
        }

        return TreeEdit::remove($tree, $ids, self::flag($arguments, 'keep_children'));
    }

    protected function change(array $tree, array $arguments): string
    {
        $ids = $this->ids($arguments);
        $items = array_filter(array_map(static fn (int $id): ?ItemDraft => TreeEdit::find($tree, $id), $ids));
        $below = 0;
        if (!self::flag($arguments, 'keep_children')) {
            foreach ($items as $item) {
                $below += $this->count($item->children);
            }
        }

        return sprintf(
            'Remove %d item(s): %s%s',
            \count($ids),
            implode(', ', array_map(fn (ItemDraft $item): string => sprintf('"%s"', $this->label($item)), \array_slice(array_values($items), 0, 8))),
            $below > 0 ? sprintf(', and the %d item(s) under them', $below) : '',
        );
    }

    protected function result(MenuTree $before, SaveResult $saved, array $arguments): CapabilityResult
    {
        return CapabilityResult::ok(
            sprintf('Removed from the menu "%s": %d item(s) of the %d that it had.', $saved->tree->menu->name, $before->menu->itemCount - $saved->tree->menu->itemCount, $before->menu->itemCount),
            ['menu_id' => $saved->tree->menu->id, 'item_count' => $saved->tree->menu->itemCount, 'version' => $saved->tree->version],
        );
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return list<int>
     */
    private function ids(array $arguments): array
    {
        return array_values(array_unique(array_map(intval(...), (array) ($arguments['item_ids'] ?? []))));
    }

    /** @param list<ItemDraft> $items */
    private function count(array $items): int
    {
        $count = 0;
        foreach ($items as $item) {
            $count += 1 + $this->count($item->children);
        }

        return $count;
    }
}
