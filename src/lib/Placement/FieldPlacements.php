<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Placement;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\Content\VersionInfo;
use Masilia\Contracts\IbexaMenus\Value\Placement;
use Masilia\IbexaMenus\FieldType\MenuItem\Value;
use Throwable;

/**
 * The placements that a content carries in its field `menuitem`. The field is translatable, but a content is in a menu once: only the field in the
 * main language of the content counts (the others only carry the same value along). It is not the initial language of the version: that is
 * the language the version was made for, so a translation has its own.
 *
 * @internal
 */
final readonly class FieldPlacements
{
    public function __construct(private ContentService $contents)
    {
    }

    /** @return list<Placement> */
    public function of(Content $content): array
    {
        $placements = [];
        foreach ($content->getFieldsByLanguage($content->getContentInfo()->mainLanguageCode) as $field) {
            if ($field->fieldTypeIdentifier === 'menuitem' && $field->value instanceof Value) {
                array_push($placements, ...$field->value->placements);
            }
        }

        return $placements;
    }

    /**
     * The placements of the version that the published one replaced: the latest archived version. Null when there is none (the first
     * publish) or when it cannot be read: nothing is then taken as removed.
     *
     * @return list<Placement>|null
     */
    public function previous(Content $published): ?array
    {
        try {
            $previous = null;
            foreach ($this->contents->loadVersions($published->getContentInfo(), VersionInfo::STATUS_ARCHIVED) as $version) {
                if ($previous === null || $version->getVersionNo() > $previous->getVersionNo()) {
                    $previous = $version;
                }
            }

            return $previous === null ? null : $this->of($this->contents->loadContentByVersionInfo($previous));
        } catch (Throwable) {
            return null;
        }
    }
}
