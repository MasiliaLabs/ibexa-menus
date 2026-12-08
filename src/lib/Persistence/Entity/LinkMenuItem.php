<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Persistence\Entity;

use Doctrine\ORM\Mapping as ORM;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;

/**
 * A link to an address.
 *
 * @internal
 */
#[ORM\Entity]
class LinkMenuItem extends MenuItem
{
    public function kind(): ItemKind
    {
        return ItemKind::Link;
    }
}
