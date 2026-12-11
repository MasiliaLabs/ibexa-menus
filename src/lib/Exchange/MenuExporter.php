<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Exchange;

use Masilia\Contracts\IbexaMenus\Exception\MenuNotFound;
use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\Menu;
use Masilia\Contracts\IbexaMenus\Value\MenuTree;
use Masilia\IbexaMenus\Api\TreeMapper;
use Masilia\IbexaMenus\Language\Languages;

/**
 * The menus as a file that another environment can import (`masilia-menus/1`): the same keys as the Kaliop step, with the sites and the
 * contents named by remote id, since the ids are not the same everywhere. What has its default value is left out (a group has no address,
 * an item is active).
 *
 *   { "format": "masilia-menus/1", "menus": [ { name, type, remote_id, scope | root_location_remote_id | root_location_id, items: […] } ] }
 *
 * @internal
 */
final readonly class MenuExporter
{
    public const string FORMAT = 'masilia-menus/1';

    public function __construct(
        private MenuService $menus,
        private Languages $languages,
        private ContentReferences $references,
    ) {
    }

    /**
     * @param list<int>|null $ids the menus to export; null for all of them
     *
     * @throws MenuNotFound
     */
    public function export(?array $ids = null): ExportResult
    {
        $ids ??= array_map(static fn (Menu $menu): int => $menu->id, $this->menus->listMenus());
        sort($ids);

        $warnings = [];
        $menus = [];
        foreach ($ids as $id) {
            $menus[] = $this->menuDocument($this->menus->loadTree($id), $warnings);
        }

        return new ExportResult(['format' => self::FORMAT, 'menus' => $menus], $warnings);
    }

    /**
     * @param list<string> $warnings
     *
     * @return array<string, mixed>
     */
    public function menuDocument(MenuTree $tree, array &$warnings): array
    {
        $menu = $tree->menu;
        $document = ['name' => $menu->name, 'type' => $menu->type, 'remote_id' => $menu->remoteId];

        if ($menu->scope !== null || $menu->rootLocationId === null) {
            // What the menu is for (null: every site); its root follows from it.
            $document['scope'] = $menu->scope;
        } else {
            $remoteId = $this->references->locationRemoteId($menu->rootLocationId);
            if ($remoteId === null) {
                $warnings[] = sprintf('Menu "%s": the root location %d has no remote id that can be read; the file holds its id.', $menu->name, $menu->rootLocationId);
                $document['root_location_id'] = $menu->rootLocationId;
            } else {
                $document['root_location_remote_id'] = $remoteId;
            }
        }
        $document['items'] = $this->items($tree->items, $menu->name, $warnings);

        return $document;
    }

    /**
     * @param list<Item>   $items
     * @param list<string> $warnings
     *
     * @return list<array<string, mixed>>
     */
    public function items(array $items, string $menuName, array &$warnings): array
    {
        $codes = $this->languages->codes();
        $out = [];
        foreach ($items as $item) {
            $data = ['remote_id' => $item->remoteId, 'kind' => TreeMapper::kindName($item->kind)];

            $name = $item->name->expandedTo($codes)->toArray();
            if ($name !== []) {
                $data['name'] = $name;
            }
            $url = $item->url->expandedTo($codes)->toArray();
            if ($url !== []) {
                $data['url'] = $url;
            }
            if ($item->target !== null) {
                $data['target'] = $item->target;
            }
            if (!$item->active) {
                $data['active'] = false;
            }
            if ($item->contentId !== null) {
                $remoteId = $this->references->contentRemoteId($item->contentId);
                if ($remoteId === null) {
                    $warnings[] = sprintf('Menu "%s": the content %d of the item %d has no remote id that can be read; the file holds its id.', $menuName, $item->contentId, $item->id);
                }
                $data['content'] = $remoteId === null ? ['id' => $item->contentId] : ['remote_id' => $remoteId];
            }
            if ($item->children !== []) {
                $data['children'] = $this->items($item->children, $menuName, $warnings);
            }

            $out[] = $data;
        }

        return $out;
    }
}
