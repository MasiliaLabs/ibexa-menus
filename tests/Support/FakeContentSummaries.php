<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Support;

use Masilia\IbexaMenus\Api\ContentSummaries;
use Masilia\IbexaMenus\Api\ContentSummary;
use Masilia\IbexaMenus\Api\LocationSummary;

final readonly class FakeContentSummaries implements ContentSummaries
{
    /**
     * @param array<int, ContentSummary>  $known
     * @param array<int, LocationSummary> $locations
     */
    public function __construct(private array $known = [], private array $locations = [])
    {
    }

    public function locations(array $locationIds): array
    {
        return array_intersect_key($this->locations, array_flip($locationIds));
    }

    public function find(array $contentIds): array
    {
        $found = [];
        foreach ($contentIds as $id) {
            $found[$id] = $this->known[$id] ?? ContentSummary::unavailable($id);
        }

        return $found;
    }
}
