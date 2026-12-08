<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Persistence\Entity;

use Doctrine\ORM\Mapping as ORM;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;

/**
 * A group of items, with a name and no address.
 *
 * @internal
 */
#[ORM\Entity]
class ContainerMenuItem extends MenuItem
{
    public function kind(): ItemKind
    {
        return ItemKind::Container;
    }
}
