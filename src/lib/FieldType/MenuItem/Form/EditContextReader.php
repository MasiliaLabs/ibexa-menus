<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\FieldType\MenuItem\Form;

use Ibexa\ContentForms\Data\Content\ContentCreateData;
use Ibexa\ContentForms\Data\Content\ContentUpdateData;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Throwable;

/**
 * Reads, from the data of the form of a content (to create or to update), where the content is: the field shows the menus of those places.
 *
 * @internal
 */
final readonly class EditContextReader
{
    public function __construct(private LocationService $locations)
    {
    }

    public function read(mixed $data): ?EditContext
    {
        if ($data instanceof ContentCreateData) {
            $parentIds = array_values(array_map(static fn ($struct): int => $struct->parentLocationId, $data->getLocationStructs()));

            return new EditContext(null, $this->parents($parentIds), $data->mainLanguageCode ?? '', true);
        }

        if ($data instanceof ContentUpdateData) {
            // Through the draft: ContentUpdateData::getVersionInfo() is not in ibexa/content-forms 5.0.1.
            $version = $data->getContentDraft()->getVersionInfo();
            $info = $version->getContentInfo();
            $language = $data->initialLanguageCode ?? $version->initialLanguageCode;

            $found = [];
            try {
                // A draft that was never published has no location yet: it is going to be under the locations it was created for.
                if ($info->isDraft()) {
                    $found = iterator_to_array($this->locations->loadParentLocationsForDraftContent($version), false);
                } else {
                    foreach ($this->locations->loadLocations($info) as $location) {
                        $found[] = $this->locations->loadLocation($location->parentLocationId);
                    }
                }
            } catch (Throwable) {
                // The places that cannot be read are not offered: the menus of the other places still are.
            }

            return new EditContext($info->getId(), $this->parents(array_map(static fn (Location $location): int => $location->id, $found)), $language, $language === $info->mainLanguageCode, $info->name);
        }

        return null;
    }

    /**
     * @param list<int> $locationIds
     *
     * @return list<ParentLocation>
     */
    private function parents(array $locationIds): array
    {
        $parents = [];
        foreach (array_unique($locationIds) as $id) {
            try {
                $location = $this->locations->loadLocation($id);
            } catch (Throwable) {
                continue;
            }
            $parents[] = new ParentLocation($location->id, array_map(intval(...), array_values(array_filter(explode('/', $location->pathString), static fn (string $part): bool => $part !== ''))), $location->getContentInfo()->getId());
        }

        return $parents;
    }
}
