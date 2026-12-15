<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Knp;

use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Exceptions\UnauthorizedException;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;

/**
 * The way from the root down to a page, as the ids of its locations: what KnpMenuFactory needs to mark the page that is shown and the
 * items above it.
 *
 * @internal
 */
final readonly class LocationPath
{
    public function __construct(private LocationService $locations)
    {
    }

    /**
     * @param Location|int|null $page the page that is shown (a location, or its id)
     *
     * @return list<int> the ids of the locations from the root down to the page; none when there is no page, or it cannot be read
     */
    public function of(Location|int|null $page): array
    {
        if (\is_int($page)) {
            try {
                $page = $this->locations->loadLocation($page);
            } catch (NotFoundException|UnauthorizedException) {
                return [];
            }
        }
        if (!$page instanceof Location) {
            return [];
        }

        return array_values(array_map(intval(...), array_filter(explode('/', $page->pathString), static fn (string $part): bool => $part !== '')));
    }
}
