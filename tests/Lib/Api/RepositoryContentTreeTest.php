<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Api;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\LocationList;
use Ibexa\Contracts\Core\Repository\Values\Content\VersionInfo;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\Repository\Values\Content\Location;
use Ibexa\Core\Repository\Values\ContentType\ContentType;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinition;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinitionCollection;
use Masilia\IbexaMenus\Api\RepositoryContentTree;
use PHPUnit\Framework\TestCase;

final class RepositoryContentTreeTest extends TestCase
{
    private const int FOLDER = 1;
    private const int PAGE = 2;
    private const int IMAGE = 3;

    /** @var array{offset: int, limit: int}|null */
    private ?array $asked = null;

    private function type(int $id, string $identifier, bool $container, bool $menu): ContentType
    {
        return new ContentType([
            'id' => $id,
            'identifier' => $identifier,
            'isContainer' => $container,
            'fieldDefinitions' => new FieldDefinitionCollection($menu ? [new FieldDefinition(['identifier' => 'menu_item', 'fieldTypeIdentifier' => 'menuitem'])] : [new FieldDefinition(['identifier' => 'title', 'fieldTypeIdentifier' => 'ezstring'])]),
        ]);
    }

    private function location(int $id, int $contentTypeId, bool $hiddenContent = false, bool $invisible = false, string $main = 'eng-GB'): Location
    {
        return new Location([
            'id' => $id,
            'hidden' => false,
            'invisible' => $invisible,
            'pathString' => '/1/2/'.$id.'/',
            'contentInfo' => new ContentInfo(['id' => 500 + $id, 'name' => 'Name '.$id, 'contentTypeId' => $contentTypeId, 'isHidden' => $hiddenContent, 'mainLanguageCode' => $main]),
        ]);
    }

    /**
     * @param array<int, list<Location>> $children
     * @param list<string>               $languages
     */
    private function tree(array $children, ?int $total = null, array $languages = ['eng-GB'], ?callable $names = null): RepositoryContentTree
    {
        $locations = $this->createStub(LocationService::class);
        $locations->method('loadLocation')->willReturnCallback(fn (int $id): Location => $this->location($id, self::FOLDER));
        $locations->method('loadLocationChildren')->willReturnCallback(function (Location $parent, int $offset, int $limit) use ($children, $total): LocationList {
            $this->asked = ['offset' => $offset, 'limit' => $limit];
            $all = $children[$parent->getId()] ?? [];

            return new LocationList(['locations' => \array_slice($all, $offset, $limit), 'totalCount' => $total ?? \count($all)]);
        });

        $types = $this->createStub(ContentTypeService::class);
        $types->method('loadContentTypeList')->willReturn([
            self::FOLDER => $this->type(self::FOLDER, 'folder', true, false),
            self::PAGE => $this->type(self::PAGE, 'page', false, true),
            self::IMAGE => $this->type(self::IMAGE, 'image', false, false),
        ]);

        $contents = $this->createStub(ContentService::class);
        $contents->method('loadVersionInfo')->willReturnCallback(function (ContentInfo $info) use ($names): VersionInfo {
            $version = $this->createStub(VersionInfo::class);
            $version->method('getName')->willReturnCallback(static fn (?string $language = null): ?string => $names !== null ? $names($info->id, $language) : null);

            return $version;
        });

        $config = $this->createStub(ConfigResolverInterface::class);
        $config->method('getParameter')->willReturnCallback(static fn (string $name): mixed => match ($name) {
            'languages' => $languages,
            'content.tree_root.location_id' => 2,
            default => null,
        });

        return new RepositoryContentTree($contents, $locations, $types, $config);
    }

    public function testOnlyWhatCanGoInAMenuIsListedAndContainersToWalkDownTo(): void
    {
        $page = $this->tree([62 => [
            $this->location(70, self::FOLDER),
            $this->location(71, self::PAGE),
            $this->location(72, self::IMAGE),
            $this->location(73, self::PAGE, hiddenContent: true),
            $this->location(74, self::PAGE, invisible: true),
        ]])->page(62, 0, 50);

        self::assertSame([70, 71, 73, 74], array_map(static fn ($node) => $node->locationId, $page->children), 'the image cannot go in a menu');
        self::assertSame([true, false, false, false], array_map(static fn ($node) => $node->isContainer, $page->children));
        self::assertSame([false, true, true, true], array_map(static fn ($node) => $node->eligible, $page->children));
        self::assertSame([false, false, true, true], array_map(static fn ($node) => $node->hidden, $page->children), 'hidden content, or an invisible location');
        self::assertSame(['folder', 'page'], [$page->children[0]->contentTypeIdentifier, $page->children[1]->contentTypeIdentifier]);
        self::assertSame(571, $page->children[1]->contentId);
        self::assertSame('Name 71', $page->children[1]->name);
    }

    public function testTheLocationItselfIsGivenToo(): void
    {
        $page = $this->tree([62 => []])->page(62, 0, 50);

        self::assertSame([62, 562, 'folder', true], [$page->location->locationId, $page->location->contentId, $page->location->contentTypeIdentifier, $page->location->isContainer]);
        self::assertSame([], $page->children);
        self::assertFalse($page->hasMore());
    }

    public function testThePageIsAWindowOnTheChildrenIbexaListsAndTheNextOneStartsAfterIt(): void
    {
        $all = [];
        for ($id = 70; $id < 80; ++$id) {
            $all[] = $this->location($id, $id % 2 === 0 ? self::PAGE : self::IMAGE);
        }
        $tree = $this->tree([62 => $all]);

        $first = $tree->page(62, 0, 4);
        self::assertSame(['offset' => 0, 'limit' => 4], $this->asked);
        self::assertSame([70, 72], array_map(static fn ($node) => $node->locationId, $first->children), 'the images of the window are left out, the window is still 4 long');
        self::assertSame([10, 0, 4, true], [$first->total, $first->offset, $first->scanned, $first->hasMore()]);

        $last = $tree->page(62, 8, 4);
        self::assertSame(['offset' => 8, 'limit' => 4], $this->asked);
        self::assertSame([78], array_map(static fn ($node) => $node->locationId, $last->children));
        self::assertFalse($last->hasMore());
    }

    public function testTheNameIsTheOneOfTheEditorsLanguageWhenTheMainLanguageIsAnother(): void
    {
        $names = static fn (int $contentId, ?string $language): ?string => $language === 'fre-FR' ? 'Nom '.$contentId : null;
        $tree = $this->tree([62 => [$this->location(71, self::PAGE, main: 'eng-GB'), $this->location(72, self::PAGE, main: 'fre-FR')]], languages: ['fre-FR', 'eng-GB'], names: $names);

        $page = $tree->page(62, 0, 50);

        self::assertSame(['Nom 571', 'Name 72'], array_map(static fn ($node) => $node->name, $page->children), 'no lookup when the main language is the first of the editor');
    }

    public function testTheStartIsTheRootOfTheSiteOrTheRootOfTheContent(): void
    {
        $tree = $this->tree([]);

        self::assertSame(62, $tree->startLocation(62));
        self::assertSame(2, $tree->startLocation(null));
    }

    public function testALocationThatDoesNotExistIsNotHidden(): void
    {
        $locations = $this->createStub(LocationService::class);
        $locations->method('loadLocation')->willThrowException(new NotFoundException('location', 999));
        $tree = new RepositoryContentTree($this->createStub(ContentService::class), $locations, $this->createStub(ContentTypeService::class), $this->createStub(ConfigResolverInterface::class));

        $this->expectException(NotFoundException::class);

        $tree->page(999, 0, 50);
    }
}
