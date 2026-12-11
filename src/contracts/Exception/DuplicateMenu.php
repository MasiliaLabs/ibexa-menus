<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMenus\Exception;

use RuntimeException;

/** A site (or a siteaccess) has one menu of each type. */
final class DuplicateMenu extends RuntimeException
{
    public function __construct(public readonly string $type, public readonly ?int $rootLocationId = null, public readonly ?string $scope = null)
    {
        parent::__construct($scope !== null
            ? sprintf('There is already a menu of type "%s" for "%s".', $type, $scope)
            : sprintf('There is already a menu of type "%s" for the root location %s.', $type, $rootLocationId ?? 'none'));
    }
}
