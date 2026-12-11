<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Support;

use Masilia\IbexaMenus\History\HistorySettings;

/** The size of the history, said by the test. */
final class FixedHistorySettings implements HistorySettings
{
    public function __construct(public int $size = 20)
    {
    }

    public function size(): int
    {
        return $this->size;
    }
}
