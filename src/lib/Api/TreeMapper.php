<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Api;

use Masilia\Contracts\IbexaMenus\Exception\InvalidMenu;
use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\Contracts\IbexaMenus\Value\Menu;
use Masilia\Contracts\IbexaMenus\Value\MenuDraft;
use Masilia\Contracts\IbexaMenus\Value\MenuTree;
use Masilia\Contracts\IbexaMenus\Value\Problem;

/**
 * The menus as the admin page speaks of them: the tree as JSON out, and what the page sends back as drafts. The shape of what is sent is
 * checked here (a list of objects, texts by language, known kinds); what the menu may hold is checked by the planner of the service.
 *
 * @internal
 */
final class TreeMapper
{
    /** The kinds as the API names them (the stored discriminators are an internal detail of the table). */
    private const array KINDS = ['link' => ItemKind::Link, 'container' => ItemKind::Container, 'content' => ItemKind::Content];

    public static function kindName(ItemKind $kind): string
    {
        return (string) array_search($kind, self::KINDS, true);
    }

    /** @return array{id: int, remoteId: string, name: string, type: ?string, scope: ?string, rootLocationId: ?int, root: ?array{id: int, name: string, path: list<string>}, itemCount: int} */
    public function menu(Menu $menu, ?LocationSummary $root = null): array
    {
        return [
            'id' => $menu->id,
            'remoteId' => $menu->remoteId,
            'name' => $menu->name,
            'type' => $menu->type,
            'scope' => $menu->scope,
            'rootLocationId' => $menu->rootLocationId,
            'root' => $root === null ? null : ['id' => $root->id, 'name' => $root->name, 'path' => $root->path],
            'itemCount' => $menu->itemCount,
        ];
    }

    /**
     * @param list<string>               $languages the languages of the editor: a text for every language is given to each of them
     * @param array<int, ContentSummary> $contents
     *
     * @return array{menu: array<string, mixed>, version: string, items: list<array<string, mixed>>}
     */
    public function tree(MenuTree $tree, array $languages, array $contents, ?LocationSummary $root = null): array
    {
        return [
            'menu' => $this->menu($tree->menu, $root),
            'version' => $tree->version,
            'items' => array_map(fn (Item $item): array => $this->item($item, $languages, $contents), $tree->items),
        ];
    }

    /**
     * @param list<Item> $items
     *
     * @return list<int>
     */
    public static function contentIds(array $items): array
    {
        $ids = [];
        foreach ($items as $item) {
            if ($item->contentId !== null) {
                $ids[] = $item->contentId;
            }
            array_push($ids, ...self::contentIds($item->children));
        }

        return $ids;
    }

    /**
     * @param list<string>               $languages
     * @param array<int, ContentSummary> $contents
     *
     * @return array<string, mixed>
     */
    private function item(Item $item, array $languages, array $contents): array
    {
        $content = null;
        if ($item->contentId !== null) {
            $summary = $contents[$item->contentId] ?? ContentSummary::unavailable($item->contentId);
            $content = ['id' => $summary->id, 'name' => $summary->name, 'locationId' => $summary->locationId, 'available' => $summary->available, 'hidden' => $summary->hidden];
        }

        return [
            'id' => $item->id,
            'remoteId' => $item->remoteId,
            'kind' => self::kindName($item->kind),
            'name' => (object) $item->name->expandedTo($languages)->toArray(),
            'url' => (object) $item->url->expandedTo($languages)->toArray(),
            'target' => $item->target,
            'active' => $item->active,
            'content' => $content,
            'children' => array_map(fn (Item $child): array => $this->item($child, $languages, $contents), $item->children),
        ];
    }

    /**
     * @throws InvalidMenu when the data is not a menu header
     */
    public function header(mixed $data): MenuDraft
    {
        $problems = [];
        if (!\is_array($data)) {
            throw new InvalidMenu([new Problem('menu', 'The menu must be an object.')]);
        }

        $name = $data['name'] ?? null;
        if (!\is_string($name)) {
            $problems[] = new Problem('menu.name', 'The name is a text.');
        }
        $type = $this->optionalString($data, 'type', 'menu.type', $problems);
        // A menu says what it is for with `scope` (null: every site); the root then follows from the scope. Without the key it is a menu of
        // before the scopes, and the root is read as it was.
        $scope = null;
        $root = null;
        if (\array_key_exists('scope', $data)) {
            $scope = $this->optionalString($data, 'scope', 'menu.scope', $problems);
            $scope = $scope === '' ? null : $scope;
        } else {
            $root = $this->optionalInt($data, 'rootLocationId', 'menu.rootLocationId', $problems);
        }
        $remoteId = $this->optionalString($data, 'remoteId', 'menu.remoteId', $problems);
        if ($problems !== []) {
            throw new InvalidMenu($problems);
        }

        return new MenuDraft(trim((string) $name), $type === '' ? null : $type, $root, $remoteId === '' ? null : $remoteId, $scope);
    }

    /**
     * @return list<ItemDraft>
     *
     * @throws InvalidMenu
     */
    public function drafts(mixed $items): array
    {
        $problems = [];
        $drafts = $this->level($items, 'items', $problems);
        if ($problems !== []) {
            throw new InvalidMenu($problems);
        }

        return $drafts;
    }

    /**
     * @param list<Problem> $problems
     *
     * @return list<ItemDraft>
     */
    private function level(mixed $items, string $path, array &$problems): array
    {
        if (!\is_array($items) || !array_is_list($items)) {
            $problems[] = new Problem($path, 'The items are a list.');

            return [];
        }

        $drafts = [];
        foreach ($items as $index => $data) {
            $here = $path.'.'.$index;
            if (!\is_array($data)) {
                $problems[] = new Problem($here, 'An item is an object.');
                continue;
            }

            $kind = \is_string($data['kind'] ?? null) ? (self::KINDS[$data['kind']] ?? null) : null;
            if ($kind === null) {
                $problems[] = new Problem($here.'.kind', 'The kind is one of: '.implode(', ', array_keys(self::KINDS)).'.');
                continue;
            }

            $id = $this->optionalInt($data, 'id', $here.'.id', $problems);
            $contentId = $this->optionalInt($data, 'contentId', $here.'.contentId', $problems);
            $key = $this->optionalString($data, 'key', $here.'.key', $problems);
            $remoteId = $this->optionalString($data, 'remoteId', $here.'.remoteId', $problems);
            $target = $this->optionalString($data, 'target', $here.'.target', $problems);
            $active = $data['active'] ?? true;
            if (!\is_bool($active)) {
                $problems[] = new Problem($here.'.active', 'Active is true or false.');
                $active = true;
            }

            $drafts[] = new ItemDraft(
                $kind,
                $this->text($data['name'] ?? null, $here.'.name', $problems),
                $this->text($data['url'] ?? null, $here.'.url', $problems),
                $target === '' ? null : $target,
                $active,
                $contentId,
                $id,
                $key === '' ? null : $key,
                $remoteId === '' ? null : $remoteId,
                $this->level($data['children'] ?? [], $here.'.children', $problems),
            );
        }

        return $drafts;
    }

    /** @param list<Problem> $problems */
    private function text(mixed $text, string $path, array &$problems): LocalizedText
    {
        if ($text === null) {
            return LocalizedText::empty();
        }
        if (!\is_array($text) || ($text !== [] && array_is_list($text))) {
            $problems[] = new Problem($path, 'A text is an object with one text for each language.');

            return LocalizedText::empty();
        }

        $texts = [];
        foreach ($text as $language => $value) {
            if (!\is_string($value)) {
                $problems[] = new Problem($path.'.'.$language, 'A text is a string.');
                continue;
            }
            $texts[(string) $language] = $value;
        }

        return LocalizedText::of($texts);
    }

    /**
     * @param array<array-key, mixed> $data
     * @param list<Problem>           $problems
     */
    private function optionalString(array $data, string $field, string $path, array &$problems): ?string
    {
        $value = $data[$field] ?? null;
        if ($value === null) {
            return null;
        }
        if (!\is_string($value)) {
            $problems[] = new Problem($path, 'This is a text.');

            return null;
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $data
     * @param list<Problem>           $problems
     */
    private function optionalInt(array $data, string $field, string $path, array &$problems): ?int
    {
        $value = $data[$field] ?? null;
        if ($value === null) {
            return null;
        }
        if (!\is_int($value)) {
            $problems[] = new Problem($path, 'This is a whole number.');

            return null;
        }

        return $value;
    }
}
