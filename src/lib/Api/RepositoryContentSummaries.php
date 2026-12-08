<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Api;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Throwable;

/**
 * The contents of the items, as the current user (an editor of the menus may read less than the visitors of the site, or more).
 *
 * @internal
 */
final readonly class RepositoryContentSummaries implements ContentSummaries
{
    public function __construct(
        private ContentService $contents,
        private LocationService $locations,
        private ConfigResolverInterface $config,
    ) {
    }

    public function locations(array $locationIds): array
    {
        $locationIds = array_values(array_unique($locationIds));
        if ($locationIds === []) {
            return [];
        }

        $found = [];
        $ancestors = [];
        foreach ($this->locations->loadLocationList($locationIds) as $location) {
            $found[$location->getId()] = $location;
            array_push($ancestors, ...$this->ancestorIds($location));
        }

        $names = [];
        foreach ($this->locations->loadLocationList(array_values(array_unique($ancestors))) as $ancestor) {
            $names[$ancestor->getId()] = $ancestor->getContentInfo()->name;
        }

        $summaries = [];
        foreach ($found as $id => $location) {
            $path = [];
            foreach ($this->ancestorIds($location) as $ancestorId) {
                if (isset($names[$ancestorId])) {
                    $path[] = $names[$ancestorId];
                }
            }
            $summaries[$id] = new LocationSummary($id, $location->getContentInfo()->name, $path);
        }

        return $summaries;
    }

    /** @return list<int> the locations above one, from the top, without the root of the whole tree (it has no name worth showing) */
    private function ancestorIds(Location $location): array
    {
        $ids = array_map(intval(...), array_values(array_filter(explode('/', $location->getPathString()), static fn (string $id): bool => $id !== '')));

        return \array_slice($ids, 1, -1);
    }

    public function find(array $contentIds): array
    {
        $contentIds = array_values(array_unique($contentIds));
        if ($contentIds === []) {
            return [];
        }

        // Older versions of Ibexa type the answer as an iterable: it is an array by the id of the content.
        $infos = iterator_to_array($this->contents->loadContentInfoList($contentIds));
        $mainLocations = [];
        foreach ($infos as $id => $info) {
            if ($info->mainLocationId !== null) {
                $mainLocations[$id] = $info->mainLocationId;
            }
        }
        $locations = [];
        foreach ($this->locations->loadLocationList(array_values($mainLocations)) as $location) {
            $locations[$location->getId()] = $location;
        }

        /** @var list<string> $languages */
        $languages = array_values((array) $this->config->getParameter('languages'));
        $summaries = [];
        foreach ($contentIds as $id) {
            $info = $infos[$id] ?? null;
            if ($info === null) {
                $summaries[$id] = ContentSummary::unavailable($id);
                continue;
            }

            $name = $info->name;
            try {
                $version = $this->contents->loadVersionInfo($info);
                foreach ($languages as $language) {
                    $translated = $version->getName($language);
                    if ($translated !== null && $translated !== '') {
                        $name = $translated;
                        break;
                    }
                }
            } catch (Throwable) {
                // The name of the main language is what ContentInfo has.
            }

            $location = $locations[$mainLocations[$id] ?? 0] ?? null;
            $summaries[$id] = new ContentSummary(
                $id,
                $name,
                $location?->getId(),
                $info->isPublished() && $location !== null,
                $info->isHidden() || ($location !== null && $location->isInvisible()),
            );
        }

        return $summaries;
    }
}
