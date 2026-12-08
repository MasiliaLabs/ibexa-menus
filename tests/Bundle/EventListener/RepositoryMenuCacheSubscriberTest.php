<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Bundle\EventListener;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Events\Content\DeleteContentEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\HideContentEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\PublishVersionEvent;
use Ibexa\Contracts\Core\Repository\Events\Location\HideLocationEvent;
use Ibexa\Contracts\Core\Repository\Events\Location\MoveSubtreeEvent;
use Ibexa\Contracts\Core\Repository\Events\Location\SwapLocationEvent;
use Ibexa\Contracts\Core\Repository\Events\Trash\RecoverEvent;
use Ibexa\Contracts\Core\Repository\Events\Trash\TrashEvent;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\VersionInfo;
use Ibexa\Core\Repository\Values\Content\Location;
use Ibexa\Core\Repository\Values\Content\TrashItem;
use Masilia\Bundle\IbexaMenus\EventListener\RepositoryMenuCacheSubscriber;
use Masilia\IbexaMenus\Cache\MenuCacheInvalidator;
use Masilia\IbexaMenus\HttpCache\AffectedMenus;
use Masilia\IbexaMenus\HttpCache\NameChangeDetector;
use PHPUnit\Framework\TestCase;

final class RepositoryMenuCacheSubscriberTest extends TestCase
{
    /** @var list<string> what was asked of the tables and what was invalidated, in order */
    private array $calls = [];

    /** @var array<int, list<int>> menus of each content */
    private array $byContent = [5 => [7, 9]];

    /** @var array<int, list<int>> menus of each location of a path */
    private array $byRoot = [62 => [7], 313 => [8]];

    /** @var list<array{string, VersionInfo}> */
    private array $archived = [];

    private function subscriber(): RepositoryMenuCacheSubscriber
    {
        $affected = new readonly class($this) implements AffectedMenus {
            public function __construct(private RepositoryMenuCacheSubscriberTest $test)
            {
            }

            public function byContent(array $contentIds): array
            {
                return $this->test->asked('content', $contentIds);
            }

            public function bySiteRoot(array $locationIds): array
            {
                return $this->test->asked('root', $locationIds);
            }
        };
        $caches = new readonly class($this) implements MenuCacheInvalidator {
            public function __construct(private RepositoryMenuCacheSubscriberTest $test)
            {
            }

            public function menuChanged(int $menuId): void
            {
                $this->test->record('menu:'.$menuId);
            }

            public function menusChanged(): void
            {
                $this->test->record('menus');
            }
        };

        $contents = $this->createStub(ContentService::class);
        $contents->method('loadVersions')->willReturnCallback(fn (): array => array_map(static fn (array $v): VersionInfo => $v[1], $this->archived));

        return new RepositoryMenuCacheSubscriber($affected, $caches, new NameChangeDetector($contents));
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int>
     *
     * @internal for the fakes
     */
    public function asked(string $kind, array $ids): array
    {
        $this->calls[] = $kind.':'.implode(',', $ids);
        $menus = [];
        foreach ($ids as $id) {
            array_push($menus, ...(($kind === 'content' ? $this->byContent : $this->byRoot)[$id] ?? []));
        }

        return array_values(array_unique($menus));
    }

    /** @internal for the fakes */
    public function record(string $call): void
    {
        $this->calls[] = $call;
    }

    private function location(int $id, string $path): Location
    {
        return new Location(['id' => $id, 'pathString' => $path, 'contentInfo' => new ContentInfo(['id' => 100 + $id])]);
    }

    /** @param array<string, string> $names */
    private function version(int $no, array $names): VersionInfo
    {
        $version = $this->createStub(VersionInfo::class);
        $version->method('getVersionNo')->willReturn($no);
        $version->method('getLanguageCodes')->willReturn(array_keys($names));
        $version->method('getName')->willReturnCallback(static fn (?string $language = null): ?string => $names[$language] ?? null);

        return $version;
    }

    /** @param array<string, string> $names */
    private function published(int $contentId, array $names): Content
    {
        $version = $this->version(3, $names);
        $content = $this->createStub(Content::class);
        $content->method('getId')->willReturn($contentId);
        $content->method('getContentInfo')->willReturn(new ContentInfo(['id' => $contentId]));
        $content->method('getVersionInfo')->willReturn($version);

        return $content;
    }

    public function testAContentThatIsInMenusPurgesThoseMenus(): void
    {
        $this->subscriber()->onContentEvent(new HideContentEvent(new ContentInfo(['id' => 5])));

        self::assertSame(['content:5', 'menu:7', 'menu:9'], $this->calls);
    }

    public function testAContentThatIsInNoMenuPurgesNothing(): void
    {
        $this->subscriber()->onContentEvent(new DeleteContentEvent([], new ContentInfo(['id' => 6])));

        self::assertSame(['content:6'], $this->calls);
    }

    public function testAnEditThatKeepsTheNamesPurgesNothing(): void
    {
        $this->archived = [['v', $this->version(2, ['fre-FR' => 'Cinq', 'eng-GB' => 'Five'])]];

        $this->subscriber()->onPublishVersion(new PublishVersionEvent($this->published(5, ['eng-GB' => 'Five', 'fre-FR' => 'Cinq']), $this->version(3, []), []));

        self::assertSame([], $this->calls, 'Another field changed: no menu shows it.');
    }

    public function testARenamePurgesTheMenusOfTheContent(): void
    {
        $this->archived = [['v', $this->version(2, ['eng-GB' => 'Five'])]];

        $this->subscriber()->onPublishVersion(new PublishVersionEvent($this->published(5, ['eng-GB' => 'Five!']), $this->version(3, []), []));

        self::assertSame(['content:5', 'menu:7', 'menu:9'], $this->calls);
    }

    public function testANewTranslationPurgesTheMenusOfTheContent(): void
    {
        $this->archived = [['v', $this->version(2, ['eng-GB' => 'Five'])]];

        $this->subscriber()->onPublishVersion(new PublishVersionEvent($this->published(5, ['eng-GB' => 'Five', 'fre-FR' => 'Cinq']), $this->version(3, []), []));

        self::assertSame(['content:5', 'menu:7', 'menu:9'], $this->calls);
    }

    public function testTheLatestArchivedVersionIsTheOneThatWasReplaced(): void
    {
        $this->archived = [['a', $this->version(1, ['eng-GB' => 'Old'])], ['b', $this->version(2, ['eng-GB' => 'Five'])]];

        $this->subscriber()->onPublishVersion(new PublishVersionEvent($this->published(5, ['eng-GB' => 'Five']), $this->version(3, []), []));

        self::assertSame([], $this->calls);
    }

    public function testTheFirstPublicationHasNothingToCompareAndPurgesTheMenusOfTheContent(): void
    {
        $this->subscriber()->onPublishVersion(new PublishVersionEvent($this->published(5, ['eng-GB' => 'Five']), $this->version(1, []), []));

        self::assertSame(['content:5', 'menu:7', 'menu:9'], $this->calls);
    }

    public function testALocationThatChangesPurgesTheMenuOfItsSite(): void
    {
        $page = $this->location(105, '/1/2/62/105/');

        $this->subscriber()->onLocationEvent(new HideLocationEvent($page, $page));

        self::assertSame(['root:1,2,62,105', 'menu:7'], $this->calls);
    }

    public function testAMoveBetweenSitesPurgesBothMenus(): void
    {
        $moved = $this->location(105, '/1/2/313/105/');
        $newParent = $this->location(62, '/1/2/62/');

        $this->subscriber()->onLocationEvent(new MoveSubtreeEvent($moved, $newParent));

        self::assertSame(['root:1,2,313,105,62', 'menu:8', 'menu:7'], $this->calls);
    }

    public function testASwapPurgesTheMenusOfBothLocations(): void
    {
        $this->subscriber()->onLocationEvent(new SwapLocationEvent($this->location(105, '/1/2/62/105/'), $this->location(205, '/1/2/313/205/')));

        self::assertSame(['root:1,2,62,105,313,205', 'menu:7', 'menu:8'], $this->calls);
    }

    public function testTrashingAndRecoveringPurgeTheMenuOfTheSite(): void
    {
        $page = $this->location(105, '/1/2/62/105/');
        $subscriber = $this->subscriber();

        $subscriber->onLocationEvent(new TrashEvent(null, $page));
        $subscriber->onLocationEvent(new RecoverEvent($page, new TrashItem(['id' => 105]), $this->location(62, '/1/2/62/')));

        self::assertSame(['root:1,2,62,105', 'menu:7', 'root:1,2,62,105', 'menu:7'], $this->calls);
    }

    public function testASiteWithoutMenuPurgesNothing(): void
    {
        $other = $this->location(900, '/1/2/800/900/');

        $this->subscriber()->onLocationEvent(new HideLocationEvent($other, $other));

        self::assertSame(['root:1,2,800,900'], $this->calls);
    }

    public function testItListensToTheEventsOfTheRepository(): void
    {
        $events = RepositoryMenuCacheSubscriber::getSubscribedEvents();

        self::assertCount(16, $events);
        foreach ($events as $event => $method) {
            self::assertTrue(class_exists($event), $event);
            self::assertTrue(method_exists(RepositoryMenuCacheSubscriber::class, $method), $method);
        }
    }
}
