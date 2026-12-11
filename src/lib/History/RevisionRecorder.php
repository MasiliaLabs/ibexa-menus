<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\History;

use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\IbexaMenus\Persistence\Entity\Menu;

/**
 * What the service tells the history when a menu is saved or removed. Called inside the transaction of the save: the history is written, or
 * not, with the menu.
 *
 * @internal
 */
interface RevisionRecorder
{
    /**
     * A menu was saved: remember what it is now (and, the first time, what it was).
     *
     * @param list<Item>                                         $before        the tree before the save
     * @param list<Item>                                         $after         the tree after it
     * @param array{name: string, type: ?string, scope: ?string} $headerBefore
     * @param array{name: string, type: ?string, scope: ?string} $headerAfter
     * @param string                                             $versionBefore the version of the menu before the save
     * @param string                                             $versionAfter  the version after it
     */
    public function record(Menu $menu, array $before, array $after, array $headerBefore, array $headerAfter, string $versionBefore, string $versionAfter): void;

    /** The menu is removed: so is its history. */
    public function forget(Menu $menu): void;
}
