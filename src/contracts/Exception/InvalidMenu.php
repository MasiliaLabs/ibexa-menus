<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMenus\Exception;

use InvalidArgumentException;
use Masilia\Contracts\IbexaMenus\Value\Problem;

/** The menu or its tree is refused: `problems` says what is wrong and where. */
final class InvalidMenu extends InvalidArgumentException
{
    /** @param non-empty-list<Problem> $problems */
    public function __construct(public readonly array $problems)
    {
        parent::__construct(implode(' ', array_map(static fn (Problem $problem): string => sprintf('%s: %s', $problem->path, $problem->message), $problems)));
    }
}
