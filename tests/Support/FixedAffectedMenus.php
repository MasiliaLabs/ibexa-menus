<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Support;

use Masilia\IbexaMenus\HttpCache\AffectedMenus;

/** The menus that have an item of a content, said by the test. */
final readonly class FixedAffectedMenus implements AffectedMenus
{
    /** @param list<int> $byContent */
    public function __construct(private array $byContent = [])
    {
    }

    public function byContent(array $contentIds): array
    {
        return $this->byContent;
    }

    public function bySiteRoot(array $locationIds): array
    {
        return [];
    }
}
