<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Support;

use Masilia\IbexaMenus\Language\Languages;

final readonly class FixedLanguages implements Languages
{
    /** @param list<string> $codes */
    public function __construct(private array $codes = ['eng-GB', 'fre-FR'])
    {
    }

    public function codes(): array
    {
        return $this->codes;
    }
}
