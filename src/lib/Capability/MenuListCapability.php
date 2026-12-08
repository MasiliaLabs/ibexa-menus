<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Capability;

use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\Contracts\IbexaMenus\Value\Menu;
use Masilia\IbexaMenus\Api\TreeMapper;
use Masilia\IbexaMenus\Language\Languages;

/** @internal */
final class MenuListCapability extends AbstractMenuCapability
{
    public function __construct(MenuService $menus, Languages $languages, private readonly TreeMapper $mapper)
    {
        parent::__construct($menus, $languages);
    }

    public function name(): string
    {
        return 'menu.list';
    }

    public function summary(): string
    {
        return 'List the menus of the site (id, name, type, root location, number of items).';
    }

    public function description(): string
    {
        return 'Lists the menus: the header, footer or other navigation of the sites. Each has an id, which the other menu.* capabilities take, '
            .'a type (main, footer…), the root location of the site it belongs to (null: every site) and its number of items. '
            .'Pass type to keep one type. To see the items of a menu, use menu.tree.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'type' => ['type' => 'string', 'description' => 'Keep only the menus of this type (e.g. "main")'],
            ],
        ];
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
        return [
            ['description' => 'All the menus', 'arguments' => []],
            ['description' => 'The main menus', 'arguments' => ['type' => 'main']],
        ];
    }

    public function execute(array $arguments): CapabilityResult
    {
        $type = isset($arguments['type']) ? (string) $arguments['type'] : null;
        $menus = array_values(array_filter($this->menus->listMenus(), static fn (Menu $menu): bool => $type === null || $menu->type === $type));

        return CapabilityResult::ok(
            sprintf('%d menu(s).', \count($menus)),
            ['total' => \count($menus), 'menus' => array_map($this->mapper->menu(...), $menus)],
        );
    }
}
