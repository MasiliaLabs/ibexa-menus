<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Capability;

use InvalidArgumentException;
use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\Contracts\IbexaMenus\Value\MenuTree;
use Masilia\Contracts\IbexaMenus\Value\SaveResult;
use Masilia\IbexaMenus\Edit\TreeEdit;

/** @internal */
final class MenuMoveItemCapability extends AbstractMenuWriteCapability
{
    public function name(): string
    {
        return 'menu.move_item';
    }

    public function summary(): string
    {
        return 'Move a menu item (with what is under it) to another parent or another position.';
    }

    public function description(): string
    {
        return 'Moves one item of a menu with all its children. parent_id is the id of the new parent (omit to keep the parent, null for the '
            .'top level); position is the index among the new siblings, counted without the item itself, from 0 (omit: the end when the parent '
            .'changes, the same place otherwise). An item cannot go under itself or under one of its own children. Give at least one of '
            .'parent_id and position.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['menu_id', 'item_id'],
            'properties' => [
                'menu_id' => self::menuIdProperty(),
                'item_id' => ['type' => 'integer', 'minimum' => 1],
                'parent_id' => ['oneOf' => [['type' => 'integer', 'minimum' => 1], ['type' => 'null']], 'description' => 'The new parent; null for the top level; omit to keep it'],
                'position' => ['type' => 'integer', 'minimum' => 0],
            ],
        ];
    }

    public function risk(): Risk
    {
        return Risk::WRITE;
    }

    public function examples(): array
    {
        return [
            ['description' => 'Put the item 30 under the group 22, first', 'arguments' => ['menu_id' => 1, 'item_id' => 30, 'parent_id' => 22, 'position' => 0]],
            ['description' => 'Take the item 30 out of its group, to the top level', 'arguments' => ['menu_id' => 1, 'item_id' => 30, 'parent_id' => null]],
        ];
    }

    protected function edit(array $tree, array $arguments, array $languages): array
    {
        $id = (int) ($arguments['item_id'] ?? 0);
        $where = TreeEdit::locate($tree, $id) ?? throw new InvalidArgumentException(sprintf('There is no item %d in this menu (menu.tree gives the ids).', $id));
        if (!\array_key_exists('parent_id', $arguments) && !isset($arguments['position'])) {
            throw new InvalidArgumentException('Nothing to move: give parent_id, position, or both.');
        }

        $parent = \array_key_exists('parent_id', $arguments) ? ($arguments['parent_id'] === null ? null : (int) $arguments['parent_id']) : $where['parentId'];
        [$without, $item] = TreeEdit::detach($tree, $id);
        if ($item === null) {
            throw new InvalidArgumentException(sprintf('There is no item %d in this menu.', $id));
        }
        if ($parent !== null && ($parent === $id || TreeEdit::find($item->children, $parent) !== null)) {
            throw new InvalidArgumentException('An item cannot go under itself or under one of its own children.');
        }
        $position = isset($arguments['position']) ? (int) $arguments['position'] : ($parent === $where['parentId'] ? $where['index'] : null);

        return TreeEdit::insert($without, $parent, $position, [$item]);
    }

    protected function change(array $tree, array $arguments): string
    {
        $item = TreeEdit::find($tree, (int) ($arguments['item_id'] ?? 0));
        $parent = isset($arguments['parent_id']) ? TreeEdit::find($tree, (int) $arguments['parent_id']) : null;
        $to = \array_key_exists('parent_id', $arguments) ? ($parent === null ? 'the top level' : sprintf('under "%s"', $this->label($parent))) : 'in its parent';

        return sprintf(
            'Move "%s" (item %d) to %s%s',
            $item === null ? '?' : $this->label($item),
            (int) ($arguments['item_id'] ?? 0),
            $to,
            isset($arguments['position']) ? sprintf(', at position %d', (int) $arguments['position']) : '',
        );
    }

    protected function result(MenuTree $before, SaveResult $saved, array $arguments): CapabilityResult
    {
        return CapabilityResult::ok(
            sprintf('Item %d moved in the menu "%s".', (int) $arguments['item_id'], $saved->tree->menu->name),
            ['menu_id' => $saved->tree->menu->id, 'item_id' => (int) $arguments['item_id'], 'version' => $saved->tree->version],
        );
    }
}
