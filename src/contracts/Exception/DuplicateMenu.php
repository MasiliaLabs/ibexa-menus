<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMenus\Exception;

use RuntimeException;

/** A site has one menu of each type. */
final class DuplicateMenu extends RuntimeException
{
    public function __construct(public readonly string $type, public readonly int $rootLocationId)
    {
        parent::__construct(sprintf('There is already a menu of type "%s" for the root location %d.', $type, $rootLocationId));
    }
}
