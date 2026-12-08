<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMenus\Value;

/**
 * What an item of a menu is. The values are what the database stores in the discriminator column of the items (they were chosen by
 * Doctrine for the first version of the table and must not change).
 */
enum ItemKind: string
{
    /** A link to an address (an URL, a path, an anchor). */
    case Link = 'menuitem';

    /** A link to a content of the repository: the label and the address follow the content. */
    case Content = 'contentmenuitem';

    /** A group: a name that holds items, without an address of its own. */
    case Container = 'containermenuitem';
}
