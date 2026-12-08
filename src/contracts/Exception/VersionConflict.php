<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMenus\Exception;

use RuntimeException;

/** The menu was changed by somebody else since the version that the caller read. */
final class VersionConflict extends RuntimeException
{
    public function __construct(public readonly string $expected, public readonly string $actual)
    {
        parent::__construct('The menu was changed since it was read: load it again and redo the change.');
    }
}
