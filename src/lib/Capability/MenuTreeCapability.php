<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Capability;

use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\Contracts\IbexaMenus\Exception\MenuNotFound;
use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\Contracts\IbexaMenus\Value\Menu;
use Masilia\IbexaMenus\Api\ContentSummaries;
use Masilia\IbexaMenus\Api\TreeMapper;
use Masilia\IbexaMenus\Language\Languages;
use Masilia\IbexaMenus\Security\MenuAccess;

/** @internal */
final class MenuTreeCapability extends AbstractMenuCapability
{
    public function __construct(
        MenuService $menus,
        Languages $languages,
        MenuAccess $access,
        private readonly TreeMapper $mapper,
        private readonly ContentSummaries $contents,
    ) {
        parent::__construct($menus, $languages, $access);
    }

    public function name(): string
    {
        return 'menu.tree';
    }

    public function summary(): string
    {
        return 'Read the items of a menu as a tree (ids, kinds, texts, targets, the content each item points at).';
    }

    public function description(): string
    {
        return 'Gives the items of one menu, nested as they are shown. Each item has an id (what menu.update_item, menu.move_item and '
            .'menu.remove_items take), a kind (link: a text and an address; content: a page of the site, whose name it shows unless a name is '
            .'given; container: a group with a heading), name and url by language, target, active, and its children. For a content item, '
            .'content tells whether the page is still available or hidden. version changes whenever the menu does. Read the menu before changing it.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'required' => ['menu_id'], 'properties' => ['menu_id' => self::menuIdProperty()]];
    }

    public function risk(): Risk
    {
        return Risk::READ;
    }

    public function requires(): array
    {
        return [['masilia_menu', 'view']];
    }

    public function examples(): array
    {
        return [['description' => 'The items of menu 1', 'arguments' => ['menu_id' => 1]]];
    }

    public function validate(array $arguments): ?string
    {
        try {
            $menu = $this->menus->loadMenu($this->menuId($arguments));
        } catch (MenuNotFound $e) {
            return $e->getMessage().' (menu.list gives the ids.)';
        }
        if (!$this->access->canView($menu)) {
            return self::refused($menu);
        }

        return null;
    }

    private static function refused(Menu $menu): string
    {
        return sprintf('You may not read the menu "%s": your role does not give you the menus of its site.', $menu->name);
    }

    public function execute(array $arguments): CapabilityResult
    {
        $tree = $this->menus->loadTree($this->menuId($arguments));
        if (!$this->access->canView($tree->menu)) {
            return CapabilityResult::error(self::refused($tree->menu));
        }
        $data = $this->mapper->tree($tree, $this->languages->codes(), $this->contents->find(TreeMapper::contentIds($tree->items)));

        return CapabilityResult::ok(
            sprintf('Menu "%s": %d item(s).', $tree->menu->name, $tree->menu->itemCount),
            json_decode(json_encode($data, \JSON_THROW_ON_ERROR), true, 512, \JSON_THROW_ON_ERROR),
        );
    }
}
