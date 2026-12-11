<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\History;

use RuntimeException;

/**
 * The revision does not exist, or belongs to another menu.
 *
 * @internal
 */
final class RevisionNotFound extends RuntimeException
{
    public static function withId(int $revisionId): self
    {
        return new self(sprintf('There is no revision %d of this menu.', $revisionId));
    }
}
