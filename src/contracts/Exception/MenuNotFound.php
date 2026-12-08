<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMenus\Exception;

use RuntimeException;

final class MenuNotFound extends RuntimeException
{
    public static function withId(int $id): self
    {
        return new self(sprintf('There is no menu with the id %d.', $id));
    }

    public static function withRemoteId(string $remoteId): self
    {
        return new self(sprintf('There is no menu with the remote id "%s".', $remoteId));
    }
}
