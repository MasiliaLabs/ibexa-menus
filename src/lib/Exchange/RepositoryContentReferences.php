<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Exchange;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Exceptions\UnauthorizedException;
use Ibexa\Contracts\Core\Repository\LocationService;

/**
 * The remote ids of the repository.
 *
 * @internal
 */
final readonly class RepositoryContentReferences implements ContentReferences
{
    public function __construct(
        private ContentService $contents,
        private LocationService $locations,
    ) {
    }

    public function contentId(string $remoteId): ?int
    {
        try {
            return $this->contents->loadContentInfoByRemoteId($remoteId)->getId();
        } catch (NotFoundException|UnauthorizedException) {
            return null;
        }
    }

    public function locationId(string $remoteId): ?int
    {
        try {
            return $this->locations->loadLocationByRemoteId($remoteId)->id;
        } catch (NotFoundException|UnauthorizedException) {
            return null;
        }
    }

    public function contentRemoteId(int $id): ?string
    {
        try {
            return $this->contents->loadContentInfo($id)->remoteId;
        } catch (NotFoundException|UnauthorizedException) {
            return null;
        }
    }

    public function locationRemoteId(int $id): ?string
    {
        try {
            return $this->locations->loadLocation($id)->remoteId;
        } catch (NotFoundException|UnauthorizedException) {
            return null;
        }
    }
}
