<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Capability;

use InvalidArgumentException;
use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\MenuTree;
use Masilia\Contracts\IbexaMenus\Value\SaveResult;
use Masilia\IbexaMenus\Edit\ItemArguments;
use Masilia\IbexaMenus\Edit\TreeEdit;
use Masilia\IbexaMenus\Exchange\ContentReferences;
use Masilia\IbexaMenus\Language\Languages;
use Masilia\IbexaMenus\Scope\Scopes;
use Masilia\IbexaMenus\Security\MenuAccess;

/** @internal */
final class MenuAddItemsCapability extends AbstractMenuWriteCapability
{
    public function __construct(MenuService $menus, Languages $languages, MenuAccess $access, ContentReferences $references, Scopes $scopes, private readonly ItemArguments $inputs)
    {
        parent::__construct($menus, $languages, $access, $references, $scopes);
    }

    public function name(): string
    {
        return 'menu.add_items';
    }

    public function summary(): string
    {
        return 'Add links, groups or pages to a menu, at the top or under an item.';
    }

    public function description(): string
    {
        return 'Adds items to a menu. Each item has a kind: "link" (name and url: a path like /about, an anchor #top, or http(s), mailto, tel), '
            .'"content" (content_id of a page of the site; its name is shown unless a name is given) or "container" (a group with a name and '
            .'children, no url). name and url are a string (the same for every language) or an object with one string by language. '
            .'target is "_self" or "_blank". An item may bring its own children. parent_id is the id of the item to add under (menu.tree '
            .'gives them; omit for the top level); position is the index among its siblings, from 0 (omit for the end). '
            .'The ids of the new items are in the answer.';
    }

    public function inputSchema(): array
    {
        $text = ['oneOf' => [['type' => 'string'], ['type' => 'object', 'additionalProperties' => ['type' => 'string']]], 'description' => 'A string for every language, or {"eng-GB": "…", "fre-FR": "…"}'];
        $item = [
            'type' => 'object',
            'required' => ['kind'],
            'properties' => [
                'kind' => ['type' => 'string', 'enum' => ['link', 'content', 'container']],
                'name' => $text,
                'url' => $text,
                'target' => ['type' => 'string', 'enum' => ['_self', '_blank']],
                'active' => ['type' => 'boolean', 'description' => 'false: the item is kept but not shown (default true)'],
                'content_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'The content id of a "content" item'],
                'children' => ['type' => 'array', 'items' => ['type' => 'object'], 'description' => 'Items under this one, with the same properties'],
            ],
        ];

        return [
            'type' => 'object',
            'required' => ['menu_id', 'items'],
            'properties' => [
                'menu_id' => self::menuIdProperty(),
                'items' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 50, 'items' => $item],
                'parent_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'The id of the item to add under; omit for the top level'],
                'position' => ['type' => 'integer', 'minimum' => 0, 'description' => 'The index among the siblings, from 0; omit for the end'],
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
            ['description' => 'A link at the end of the menu', 'arguments' => ['menu_id' => 1, 'items' => [['kind' => 'link', 'name' => ['eng-GB' => 'Docs', 'fre-FR' => 'Documentation'], 'url' => '/docs']]]],
            ['description' => 'A page under the item 25, first', 'arguments' => ['menu_id' => 1, 'parent_id' => 25, 'position' => 0, 'items' => [['kind' => 'content', 'content_id' => 184]]]],
        ];
    }

    protected function edit(array $tree, array $arguments, array $languages): array
    {
        $new = $this->inputs->drafts($arguments['items'] ?? null);
        $this->checkContents($new);

        return TreeEdit::insert(
            $tree,
            isset($arguments['parent_id']) ? (int) $arguments['parent_id'] : null,
            isset($arguments['position']) ? (int) $arguments['position'] : null,
            $new,
        );
    }

    protected function change(array $tree, array $arguments): string
    {
        $items = $this->inputs->drafts($arguments['items'] ?? null);
        $parent = isset($arguments['parent_id']) ? TreeEdit::find($tree, (int) $arguments['parent_id']) : null;

        return sprintf(
            'Add %d item(s): %s, %s%s',
            \count($items),
            implode(', ', array_map(fn (ItemDraft $item): string => sprintf('"%s" (%s)', $this->label($item), $item->kind->name), \array_slice($items, 0, 5))),
            $parent === null ? 'at the top level' : sprintf('under "%s"', $this->label($parent)),
            isset($arguments['position']) ? sprintf(', at position %d', (int) $arguments['position']) : '',
        );
    }

    protected function result(MenuTree $before, SaveResult $saved, array $arguments): CapabilityResult
    {
        $added = \count($saved->idMap);

        return CapabilityResult::ok(
            sprintf('Added %d item(s) to the menu "%s".', $added, $saved->tree->menu->name),
            ['menu_id' => $saved->tree->menu->id, 'added' => $saved->idMap, 'version' => $saved->tree->version],
        );
    }

    /** @param list<ItemDraft> $items */
    private function checkContents(array $items): void
    {
        foreach ($items as $item) {
            if ($item->contentId !== null && $this->references->contentRemoteId($item->contentId) === null) {
                throw new InvalidArgumentException(sprintf('The content %d does not exist, or you cannot read it.', $item->contentId));
            }
            $this->checkContents($item->children);
        }
    }
}
