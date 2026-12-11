<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\History;

/**
 * How much history is kept.
 *
 * @internal
 */
interface HistorySettings
{
    /** How many revisions of a menu are kept (the baseline counts as one); 0: no history is kept. */
    public function size(): int;
}
