<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Api;

/**
 * @internal
 */
interface ContentSummaries
{
    /**
     * @param list<int> $contentIds
     *
     * @return array<int, ContentSummary> by content id, with one for each id that was asked (an unavailable one for what is gone)
     */
    public function find(array $contentIds): array;

    /**
     * @param list<int> $locationIds
     *
     * @return array<int, LocationSummary> by location id; what is gone or may not be read is left out
     */
    public function locations(array $locationIds): array;
}
