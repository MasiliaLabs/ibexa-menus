<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Capability;

use Masilia\Contracts\IbexaAi\Os\AbstractCapability;
use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\IbexaMenus\Language\Languages;
use Masilia\IbexaMenus\Security\MenuAccess;

/**
 * What the capabilities of the menus have in common: they speak of a menu by its id (menu.list gives them) and of an item by its id
 * (menu.tree gives them).
 *
 * @internal
 */
abstract class AbstractMenuCapability extends AbstractCapability
{
    public function __construct(
        protected readonly MenuService $menus,
        protected readonly Languages $languages,
        protected readonly MenuAccess $access,
    ) {
    }

    /** @param array<string, mixed> $arguments */
    protected function menuId(array $arguments): int
    {
        return (int) ($arguments['menu_id'] ?? 0);
    }

    /** What an item is called to a person: its name, or what it points at. */
    protected function label(Item|ItemDraft $item): string
    {
        $text = $item->name->resolve($this->languages->codes());
        if ($text !== null && $text !== '') {
            return $text;
        }
        if ($item->contentId !== null) {
            return sprintf('content %d', $item->contentId);
        }

        $id = $item->id;

        return $id === null ? '(unnamed)' : sprintf('item %d', $id);
    }

    /** @return array<string, mixed> */
    protected static function menuIdProperty(): array
    {
        return ['type' => 'integer', 'minimum' => 1, 'description' => 'The id of the menu (menu.list gives them)'];
    }
}
