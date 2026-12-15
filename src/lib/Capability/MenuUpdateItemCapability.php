<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Capability;

use InvalidArgumentException;
use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\Contracts\IbexaMenus\Value\MenuTree;
use Masilia\Contracts\IbexaMenus\Value\SaveResult;
use Masilia\IbexaMenus\Edit\TreeEdit;

/** @internal */
final class MenuUpdateItemCapability extends AbstractMenuWriteCapability
{
    private const array FIELDS = ['name', 'url', 'target', 'active', 'content_id'];

    public function name(): string
    {
        return 'menu.update_item';
    }

    public function summary(): string
    {
        return 'Change the name, address, target, visibility or page of one menu item.';
    }

    public function description(): string
    {
        return 'Changes one item of a menu (item_id from menu.tree). Only what is given changes. name and url: a string replaces the text '
            .'for every language; an object {"fre-FR": "…"} changes those languages and keeps the others (an empty string removes a language). '
            .'target: "_self", "_blank", or null for none. active: false hides the item without removing it. content_id: another page for '
            .'a "content" item. The kind of an item cannot change, a group has no url, and moving an item is menu.move_item.';
    }

    public function inputSchema(): array
    {
        $text = ['oneOf' => [['type' => 'string'], ['type' => 'object', 'additionalProperties' => ['type' => 'string']]]];

        return [
            'type' => 'object',
            'required' => ['menu_id', 'item_id'],
            'properties' => [
                'menu_id' => self::menuIdProperty(),
                'item_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'The id of the item (menu.tree gives them)'],
                'name' => $text,
                'url' => $text,
                'target' => ['oneOf' => [['type' => 'string', 'enum' => ['_self', '_blank']], ['type' => 'null']]],
                'active' => ['type' => 'boolean'],
                'content_id' => ['type' => 'integer', 'minimum' => 1],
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
            ['description' => 'Rename an item in French only', 'arguments' => ['menu_id' => 1, 'item_id' => 25, 'name' => ['fre-FR' => 'À propos']]],
            ['description' => 'Open an item in a new tab', 'arguments' => ['menu_id' => 1, 'item_id' => 30, 'target' => '_blank']],
        ];
    }

    protected function edit(array $tree, array $arguments, array $languages): array
    {
        $id = (int) ($arguments['item_id'] ?? 0);
        $item = TreeEdit::find($tree, $id) ?? throw new InvalidArgumentException(sprintf('There is no item %d in this menu (menu.tree gives the ids).', $id));
        if (array_intersect(self::FIELDS, array_keys($arguments)) === []) {
            throw new InvalidArgumentException('Nothing to change: give at least one of '.implode(', ', self::FIELDS).'.');
        }
        if (\array_key_exists('url', $arguments) && $item->kind !== ItemKind::Link) {
            throw new InvalidArgumentException(sprintf('The item %d is not a link: only a link has a url.', $id));
        }
        if (isset($arguments['content_id'])) {
            if ($item->kind !== ItemKind::Content) {
                throw new InvalidArgumentException(sprintf('The item %d is not a content item: it has no content_id.', $id));
            }
            if ($this->references->contentRemoteId((int) $arguments['content_id']) === null) {
                throw new InvalidArgumentException(sprintf('The content %d does not exist, or you cannot read it.', (int) $arguments['content_id']));
            }
        }

        return TreeEdit::update($tree, $id, fn (ItemDraft $draft): ItemDraft => new ItemDraft(
            $draft->kind,
            \array_key_exists('name', $arguments) ? $this->merge($draft->name, $arguments['name'], 'name', $languages) : $draft->name,
            \array_key_exists('url', $arguments) ? $this->merge($draft->url, $arguments['url'], 'url', $languages) : $draft->url,
            \array_key_exists('target', $arguments) ? ($arguments['target'] === null ? null : (string) $arguments['target']) : $draft->target,
            isset($arguments['active']) ? (bool) $arguments['active'] : $draft->active,
            isset($arguments['content_id']) ? (int) $arguments['content_id'] : $draft->contentId,
            $draft->id,
            $draft->key,
            $draft->remoteId,
            $draft->children,
        ));
    }

    protected function change(array $tree, array $arguments): string
    {
        $item = TreeEdit::find($tree, (int) ($arguments['item_id'] ?? 0));

        return sprintf(
            'Change %s: %s',
            $item === null ? 'an item' : sprintf('"%s" (item %d)', $this->label($item), (int) $item->id),
            implode(', ', array_map(static fn (string $field): string => $field.' → '.json_encode($arguments[$field], \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES), array_values(array_intersect(self::FIELDS, array_keys($arguments))))),
        );
    }

    protected function result(MenuTree $before, SaveResult $saved, array $arguments): CapabilityResult
    {
        return CapabilityResult::ok(
            sprintf('Item %d of the menu "%s" changed.', (int) $arguments['item_id'], $saved->tree->menu->name),
            ['menu_id' => $saved->tree->menu->id, 'item_id' => (int) $arguments['item_id'], 'version' => $saved->tree->version],
        );
    }

    /** @param list<string> $languages */
    private function merge(LocalizedText $current, mixed $patch, string $field, array $languages): LocalizedText
    {
        if (\is_string($patch)) {
            return LocalizedText::of([LocalizedText::ANY => $patch]);
        }
        if (!\is_array($patch)) {
            throw new InvalidArgumentException(sprintf('%s is a string, or an object with a string by language.', $field));
        }

        $text = $current->expandedTo($languages);
        foreach ($patch as $language => $value) {
            $text = $text->with((string) $language, \is_string($value) && $value !== '' ? $value : null);
        }

        return $text;
    }
}
