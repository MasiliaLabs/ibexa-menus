<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Api;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\SearchService;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Ibexa\Contracts\Core\Repository\Values\Content\LocationQuery;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion\ContentName;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion\ContentTypeIdentifier;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion\LogicalAnd;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion\Subtree;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\SortClause\ContentName as SortContentName;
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
        private SearchService $search,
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
        $hidden = $this->hiddenTypes();
        $nodes = [];
        foreach ($children as $child) {
            $type = $types[$child->getContentInfo()->contentTypeId] ?? null;
            // A page that cannot go in a menu is of no use here; a container is kept, one may walk down it. A type the site leaves out is not shown.
            if ($type === null || \in_array($type->getIdentifier(), $hidden, true) || (!$type->isContainer() && !$this->eligible($type))) {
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

    public function search(int $locationId, string $text, int $limit): array
    {
        // The wildcards of the search are the engine's: what the person types is only text.
        $text = trim(str_replace(['*', '?'], ' ', $text));
        if ($text === '') {
            return [];
        }

        $root = $this->locations->loadLocation($locationId);
        $eligible = $this->eligibleTypes();
        if ($eligible === []) {
            return [];
        }

        $query = new LocationQuery();
        $query->filter = new LogicalAnd([
            new Subtree($root->getPathString()),
            new ContentTypeIdentifier(array_values(array_map(static fn (ContentType $type): string => $type->getIdentifier(), $eligible))),
        ]);
        $query->query = new ContentName('*'.$text.'*');
        $query->sortClauses = [new SortContentName()];
        $query->limit = max(1, $limit);

        $ids = [];
        foreach ($this->search->findLocations($query)->searchHits as $hit) {
            if ($hit->valueObject->getId() !== $root->getId()) {
                $ids[] = $hit->valueObject->getId();
            }
        }

        // What the index says of a location (hidden, for one) is what it was when the page was indexed, and the index lags: the places are read again.
        $places = [];
        foreach ($ids === [] ? [] : $this->locations->loadLocationList($ids) as $place) {
            $places[$place->getId()] = $place;
        }
        $nodes = [];
        foreach ($ids as $id) {
            $location = $places[$id] ?? null;
            $type = $location === null ? null : ($eligible[$location->getContentInfo()->contentTypeId] ?? null);
            if ($location !== null && $type !== null) {
                $nodes[] = $this->node($location, $type);
            }
        }

        return $nodes;
    }

    /** @return list<string> the identifiers of the content types that the site leaves out of the tree */
    private function hiddenTypes(): array
    {
        $setting = $this->config->getParameter('content_tree', 'masilia_ibexa_menus');
        $hidden = \is_array($setting) ? ($setting['hidden_content_types'] ?? []) : [];

        return \is_array($hidden) ? array_values(array_filter($hidden, \is_string(...))) : [];
    }

    /** @return array<int, ContentType> the content types that can go in a menu, by id */
    private function eligibleTypes(): array
    {
        $types = [];
        foreach ($this->types->loadContentTypeGroups() as $group) {
            foreach ($this->types->loadContentTypes($group) as $type) {
                if ($this->eligible($type)) {
                    $types[$type->id] = $type;
                }
            }
        }

        return $types;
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
