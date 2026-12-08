<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Resolver;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Core\MVC\Symfony\Routing\UrlAliasRouter;
use Psr\Log\LoggerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Throwable;

/**
 * Looks the contents up as the current user: what the user may not read is not in the menu, as if it was not there.
 *
 * @internal
 */
final readonly class RepositoryContentLinkResolver implements ContentLinkResolver
{
    public function __construct(
        private ContentService $contents,
        private LocationService $locations,
        private UrlGeneratorInterface $router,
        private LoggerInterface $logger,
    ) {
    }

    public function find(array $contentIds, array $languages, ?string $siteAccess): array
    {
        if ($contentIds === []) {
            return [];
        }
        $contentIds = array_values(array_unique($contentIds));

        // The list leaves out what is gone or what the user may not read: both look the same from here.
        // Older versions of Ibexa type the answer as an iterable: it is an array by the id of the content.
        $infos = iterator_to_array($this->contents->loadContentInfoList($contentIds));
        $mainLocations = [];
        foreach ($contentIds as $id) {
            $info = $infos[$id] ?? null;
            if ($info === null) {
                $this->logger->debug('A menu item leaves out content {id}: it does not exist or the user may not read it.', ['id' => $id]);
                continue;
            }
            if (!$info->isPublished() || $info->isTrashed() || $info->isHidden() || $info->mainLocationId === null) {
                $this->logger->debug('A menu item leaves out content {id}: it is not published, in the trash or hidden.', ['id' => $id]);
                continue;
            }
            $mainLocations[$id] = $info->mainLocationId;
        }

        $locations = [];
        foreach ($this->locations->loadLocationList(array_values($mainLocations)) as $location) {
            $locations[$location->getId()] = $location;
        }

        $links = [];
        foreach ($mainLocations as $id => $locationId) {
            $location = $locations[$locationId] ?? null;
            if ($location === null || $location->isInvisible()) {
                $this->logger->debug('A menu item leaves out content {id}: its location is hidden or the user may not read it.', ['id' => $id]);
                continue;
            }

            try {
                $info = $location->getContentInfo();
                $names = $this->contents->loadVersionInfo($info);
                $name = null;
                foreach ($languages as $language) {
                    $name = $names->getName($language);
                    if ($name !== null && $name !== '') {
                        break;
                    }
                }
                $name = $name !== null && $name !== '' ? $name : $info->name;

                $parameters = ['location' => $location];
                if ($siteAccess !== null && $siteAccess !== '') {
                    $parameters['siteaccess'] = $siteAccess;
                }
                $links[$id] = new ContentLink(
                    $id,
                    $location->getId(),
                    $location->remoteId,
                    $name,
                    $this->router->generate(UrlAliasRouter::URL_ALIAS_ROUTE_NAME, $parameters, UrlGeneratorInterface::ABSOLUTE_URL),
                    $location->getPathString(),
                );
            } catch (Throwable $e) {
                $this->logger->warning('A menu item leaves out content {id}: {message}', ['id' => $id, 'message' => $e->getMessage(), 'exception' => $e]);
            }
        }

        return $links;
    }
}
