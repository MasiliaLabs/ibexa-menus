<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Language;

/**
 * The languages that a text of a menu is written in: those of the repository.
 *
 * @internal
 */
interface Languages
{
    /** @return list<string> the codes ("eng-GB"), by repository order */
    public function codes(): array;
}
