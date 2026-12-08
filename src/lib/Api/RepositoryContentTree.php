<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Api;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Ibexa\Contracts\Core\Repository\Values\ContentType\ContentType;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Masilia\IbexaMenus\FieldType\MenuItem\Type;
use Throwable;

/**
 * The children of a location are read from the database (not the search index: it lags a few seconds behind a write, and the field
 * `menuitem` is not indexed), in the order Ibexa sorts them, and only what the user may read.
 *
 * @internal
 */
final readonly class RepositoryContentTree implements ContentTree
{
    public function __construct(
        private ContentService $contents,
        private LocationService $locations,
        private ContentTypeService $types,
        private ConfigResolverInterface $config,
    ) {
    }

    public function startLocation(?int $rootLocationId): int
    {
        return $rootLocationId ?? (int) $this->config->getParameter('content.tree_root.location_id');
    }

    public function page(int $locationId, int $offset, int $limit): ContentTreePage
    {
        $location = $this->locations->loadLocation($locationId);
        $list = $this->locations->loadLocationChildren($location, max(0, $offset), max(1, $limit));
        $children = array_values($list->locations);

        $types = $this->typesOf([$location, ...$children]);
        $nodes = [];
        foreach ($children as $child) {
            $type = $types[$child->getContentInfo()->contentTypeId] ?? null;
            // A page that cannot go in a menu is of no use here; a container is kept, one may walk down it.
            if ($type === null || (!$type->isContainer() && !$this->eligible($type))) {
                continue;
            }
            $nodes[] = $this->node($child, $type);
        }

        $own = $types[$location->getContentInfo()->contentTypeId] ?? null;

        return new ContentTreePage(
            $own === null ? $this->unknown($location) : $this->node($location, $own),
            $nodes,
            $list->getTotalCount(),
            max(0, $offset),
            \count($children),
        );
    }

    /**
     * @param list<Location> $locations
     *
     * @return array<int, ContentType>
     */
    private function typesOf(array $locations): array
    {
        $ids = array_values(array_unique(array_map(static fn (Location $location): int => $location->getContentInfo()->contentTypeId, $locations)));
        $types = [];
        foreach ($this->types->loadContentTypeList($ids) as $type) {
            $types[$type->id] = $type;
        }

        return $types;
    }

    private function eligible(ContentType $type): bool
    {
        return $type->hasFieldDefinitionOfType(Type::IDENTIFIER);
    }

    private function node(Location $location, ContentType $type): ContentTreeNode
    {
        $info = $location->getContentInfo();

        return new ContentTreeNode(
            $location->getId(),
            $info->getId(),
            $this->name($info),
            $type->getIdentifier(),
            $type->isContainer(),
            $this->eligible($type),
            $info->isHidden() || $location->isHidden() || $location->isInvisible(),
        );
    }

    private function unknown(Location $location): ContentTreeNode
    {
        $info = $location->getContentInfo();

        return new ContentTreeNode($location->getId(), $info->getId(), $this->name($info), '', true, false, $info->isHidden() || $location->isHidden() || $location->isInvisible());
    }

    /** The name in the language of the editor, else the one of the main language (what ContentInfo has). */
    private function name(ContentInfo $info): string
    {
        /** @var list<string> $languages */
        $languages = array_values((array) $this->config->getParameter('languages'));
        if ($languages === [] || $languages[0] === $info->mainLanguageCode) {
            return $info->name;
        }

        try {
            $version = $this->contents->loadVersionInfo($info);
            foreach ($languages as $language) {
                $translated = $version->getName($language);
                if ($translated !== null && $translated !== '') {
                    return $translated;
                }
            }
        } catch (Throwable) {
            // The name of the main language is what ContentInfo has.
        }

        return $info->name;
    }
}
