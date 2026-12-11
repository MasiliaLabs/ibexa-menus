<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Exchange;

use Masilia\Contracts\IbexaMenus\Exception\InvalidMenu;
use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\Contracts\IbexaMenus\Value\Menu;
use Masilia\Contracts\IbexaMenus\Value\MenuDraft;
use Masilia\Contracts\IbexaMenus\Value\MenuTree;
use Masilia\Contracts\IbexaMenus\Value\Problem;
use Masilia\IbexaMenus\Api\TreeMapper;

/**
 * A document (what a migration says) into what the menu service takes. The rules of what is a valid menu are those of the API: the
 * document is put in the shape the API reads, then read by the same mapper, so that an error has the same path ("items.0.children.1.name").
 *
 *  - an item that has the `remote_id` of an item of the menu is that item (it keeps its id), the others are new;
 *  - a content is named by `remote_id` (the same on every environment) or by `id`;
 *  - a text that is a string is meant for every language.
 *
 * @internal
 */
final readonly class DocumentMapper
{
    public function __construct(
        private ContentReferences $references,
        private TreeMapper $mapper,
    ) {
    }

    /**
     * The header of the menu: what the document says, else what the menu has (an update), else nothing. The remote id of a menu that
     * exists is not changed.
     *
     * @throws InvalidMenu
     */
    public function header(MenuDocument $document, ?Menu $existing = null): MenuDraft
    {
        $problems = [];
        $scope = $existing?->scope;
        $root = $existing?->rootLocationId;
        if ($document->has('scope')) {
            // What the menu is for: its root follows from it.
            $scope = $document->get('scope');
            $root = null;
            if ($scope !== null && !\is_string($scope)) {
                $problems[] = new Problem('menu.scope', 'The scope is a text (a site or a siteaccess), or null for every site.');
                $scope = null;
            }
        } elseif ($document->get('root_location_remote_id') !== null) {
            // A root alone: a menu of before the scopes.
            $scope = null;
            $remoteId = $document->get('root_location_remote_id');
            $root = \is_string($remoteId) ? $this->references->locationId($remoteId) : null;
            if ($root === null) {
                $problems[] = new Problem('menu.root_location_remote_id', \is_string($remoteId) ? sprintf('No location has the remote id "%s".', $remoteId) : 'The remote id of the root is a text.');
            }
        } elseif ($document->has('root_location_id')) {
            $scope = null;
            $root = $document->get('root_location_id');
        }

        if ($problems !== []) {
            throw new InvalidMenu($problems);
        }

        $header = [
            'name' => $document->has('name') ? $document->get('name') : $existing?->name,
            'type' => $document->has('type') ? $document->get('type') : $existing?->type,
            'rootLocationId' => $root,
            'remoteId' => $existing->remoteId ?? $document->get('remote_id'),
        ];
        if ($scope !== null || $document->has('scope')) {
            $header['scope'] = $scope;
        }

        return $this->mapper->header($header);
    }

    /**
     * The items of the menu: those of the document, or (it says nothing of them) those that the menu has.
     *
     * @return list<ItemDraft>
     *
     * @throws InvalidMenu
     */
    public function items(MenuDocument $document, ?MenuTree $existing = null): array
    {
        if ($document->items === null) {
            return $existing === null ? [] : $this->keep($existing->items);
        }

        $known = [];
        if ($existing !== null) {
            $this->remoteIds($existing->items, $known);
        }

        $problems = [];
        $level = $this->level($document->items, 'items', $known, $problems);
        if ($problems !== []) {
            throw new InvalidMenu($problems);
        }

        return $this->mapper->drafts($level);
    }

    /**
     * @param list<Item>         $items
     * @param array<string, int> $known
     */
    private function remoteIds(array $items, array &$known): void
    {
        foreach ($items as $item) {
            $known[$item->remoteId] = $item->id;
            $this->remoteIds($item->children, $known);
        }
    }

    /**
     * @param list<Item> $items
     *
     * @return list<ItemDraft>
     */
    private function keep(array $items): array
    {
        return array_map(fn (Item $item): ItemDraft => new ItemDraft(
            $item->kind,
            $item->name,
            $item->url,
            $item->target,
            $item->active,
            $item->contentId,
            $item->id,
            null,
            null,
            $this->keep($item->children),
        ), $items);
    }

    /**
     * The items in the shape the API reads. What is not what it expects is passed on as it is: the mapper of the API says so, with its path.
     *
     * @param array<string, int> $known
     * @param list<Problem>      $problems
     *
     * @return array<mixed>
     */
    private function level(mixed $items, string $path, array $known, array &$problems): array
    {
        if (!\is_array($items)) {
            return [];
        }

        $level = [];
        foreach ($items as $index => $item) {
            if (!\is_array($item)) {
                $level[$index] = $item;
                continue;
            }
            $here = $path.'.'.$index;

            $api = [
                'kind' => $item['kind'] ?? null,
                'name' => $this->text($item['name'] ?? null),
                'url' => $this->text($item['url'] ?? null),
                'target' => $item['target'] ?? null,
                'active' => $item['active'] ?? true,
                'children' => $this->level($item['children'] ?? [], $here.'.children', $known, $problems),
            ];

            $remoteId = $item['remote_id'] ?? null;
            if (\is_string($remoteId) && $remoteId !== '') {
                if (isset($known[$remoteId])) {
                    $api['id'] = $known[$remoteId];
                } else {
                    $api['remoteId'] = $remoteId;
                    $api['key'] = $remoteId;
                }
            }

            $content = $item['content'] ?? null;
            if (\is_array($content)) {
                if (isset($content['remote_id'])) {
                    $contentId = \is_string($content['remote_id']) ? $this->references->contentId($content['remote_id']) : null;
                    if ($contentId === null) {
                        $problems[] = new Problem($here.'.content', \is_string($content['remote_id']) ? sprintf('No content has the remote id "%s".', $content['remote_id']) : 'The remote id of a content is a text.');
                    }
                    $api['contentId'] = $contentId;
                } elseif (isset($content['id'])) {
                    $api['contentId'] = $content['id'];
                }
            } elseif ($content !== null) {
                $problems[] = new Problem($here.'.content', 'A content is { remote_id: … } or { id: … }.');
            }

            $level[$index] = $api;
        }

        return $level;
    }

    /** A string is the text for every language (the planner gives it to each one the menu has). */
    private function text(mixed $text): mixed
    {
        return \is_string($text) ? [LocalizedText::ANY => $text] : $text;
    }
}
