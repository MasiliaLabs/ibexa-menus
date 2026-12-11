<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Bundle\EventListener;

use Error;
use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Events\Content\DeleteContentEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\PublishVersionEvent;
use Ibexa\Contracts\Core\Repository\Events\Trash\DeleteTrashItemEvent;
use Ibexa\Contracts\Core\Repository\Events\Trash\EmptyTrashEvent;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\Field;
use Ibexa\Contracts\Core\Repository\Values\Content\Trash\TrashItemDeleteResult;
use Ibexa\Contracts\Core\Repository\Values\Content\Trash\TrashItemDeleteResultList;
use Ibexa\Contracts\Core\Repository\Values\Content\TrashItem;
use Ibexa\Core\Repository\Values\Content\Content;
use Ibexa\Core\Repository\Values\Content\VersionInfo;
use LogicException;
use Masilia\Bundle\IbexaMenus\EventListener\ContentDeleteSubscriber;
use Masilia\Bundle\IbexaMenus\EventListener\ContentPublishSubscriber;
use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\Contracts\IbexaMenus\Value\MenuDraft;
use Masilia\Contracts\IbexaMenus\Value\Placement;
use Masilia\IbexaMenus\FieldType\MenuItem\Value;
use Masilia\IbexaMenus\Persistence\DoctrineMenuService;
use Masilia\IbexaMenus\Placement\FieldPlacements;
use Masilia\IbexaMenus\Placement\PlacementPlanner;
use Masilia\IbexaMenus\Placement\PlacementSynchronizer;
use Masilia\IbexaMenus\Security\MenuAccess;
use Masilia\IbexaMenus\Tests\Support\FixedAffectedMenus;
use Masilia\IbexaMenus\Tests\Support\FixedLanguages;
use Masilia\IbexaMenus\Tests\Support\InMemoryMenuRepository;
use Masilia\IbexaMenus\Tests\Support\Installation;
use Masilia\IbexaMenus\Tests\Support\Permissions;
use Masilia\IbexaMenus\Tests\Support\RecordingInvalidator;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

final class ContentSubscribersTest extends TestCase
{
    private const int CONTENT = 12;

    private DoctrineMenuService $service;
    private int $menu;
    private int $group;

    protected function setUp(): void
    {
        $repository = new InMemoryMenuRepository();
        $this->service = new DoctrineMenuService($repository, new FixedLanguages(), new RecordingInvalidator($repository), Installation::scopes());
        $this->menu = $this->service->createMenu(new MenuDraft('Main', 'main', 62))->id;
        $result = $this->service->saveTree($this->menu, [
            new ItemDraft(ItemKind::Container, LocalizedText::of(['eng-GB' => 'Group']), LocalizedText::empty(), null, true, null, null, 'group'),
        ], $this->service->loadTree($this->menu)->version);
        $this->group = $result->idMap['group'];
    }

    /** @param list<Placement> $placements */
    private function content(array $placements, string $initial = 'eng-GB', int $version = 2): Content
    {
        return new Content([
            'versionInfo' => new VersionInfo(['contentInfo' => $info = new ContentInfo(['id' => self::CONTENT, 'mainLanguageCode' => 'eng-GB']), 'versionNo' => $version, 'initialLanguageCode' => $initial]),
            'internalFields' => [
                // The main language carries the value; the other language carries another one that must not count.
                new Field(['fieldDefIdentifier' => 'menu_item', 'languageCode' => 'eng-GB', 'fieldTypeIdentifier' => 'menuitem', 'value' => new Value(...$placements)]),
                new Field(['fieldDefIdentifier' => 'menu_item', 'languageCode' => 'fre-FR', 'fieldTypeIdentifier' => 'menuitem', 'value' => new Value(new Placement(null, 999, null, 0))]),
                new Field(['fieldDefIdentifier' => 'title', 'languageCode' => 'eng-GB', 'fieldTypeIdentifier' => 'ibexa_string', 'value' => 'a title']),
            ],
        ]);
    }

    /** @param list<array{int, Content}> $archived the older versions the repository knows */
    private function publish(Content $content, array $archived = [], array $translations = []): void
    {
        $contents = $this->createStub(ContentService::class);
        $contents->method('loadVersions')->willReturn(array_map(static fn (array $a): VersionInfo => $a[1]->getVersionInfo(), $archived));
        $contents->method('loadContentByVersionInfo')->willReturnCallback(static function (VersionInfo $info) use ($archived): Content {
            foreach ($archived as [$no, $old]) {
                if ($old->getVersionInfo()->getVersionNo() === $info->getVersionNo()) {
                    return $old;
                }
            }
            throw new LogicException('unknown version');
        });

        (new ContentPublishSubscriberFactory())($contents, $this->service, Permissions::all($this->createStub(PermissionResolver::class)))->onPublishVersion(new PublishVersionEvent($content, $content->getVersionInfo(), $translations));
    }

    private function outline(): string
    {
        return $this->describe($this->service->loadTree($this->menu)->items);
    }

    /** @param list<Item> $items */
    private function describe(array $items): string
    {
        return implode(' ', array_map(fn (Item $item): string => ($item->contentId !== null ? 'page'.$item->contentId : ($item->name->get('eng-GB') ?? '?')).($item->children === [] ? '' : '('.$this->describe($item->children).')'), $items));
    }

    public function testThePlacementsOfTheMainLanguageArePutInTheMenu(): void
    {
        $this->publish($this->content([new Placement(null, $this->menu, $this->group, 0)]));

        self::assertSame('Group(page12)', $this->outline(), 'the placement of the other language (menu 999) is not read');
    }

    public function testAPlacementTheNewVersionDroppedIsRemoved(): void
    {
        $this->publish($this->content([new Placement(null, $this->menu, $this->group, 0)]));
        $id = $this->service->loadTree($this->menu)->items[0]->children[0]->id;

        $this->publish($this->content([], version: 3), [[2, $this->content([new Placement($id, $this->menu, $this->group, 0)], version: 2)]]);

        self::assertSame('Group', $this->outline());
    }

    public function testNothingIsRemovedWhenThePreviousVersionCannotBeRead(): void
    {
        $this->publish($this->content([new Placement(null, $this->menu, $this->group, 0)]));
        $contents = $this->createStub(ContentService::class);
        $contents->method('loadVersions')->willThrowException(new RuntimeException('no access'));
        $content = $this->content([], version: 3);

        (new ContentPublishSubscriberFactory())($contents, $this->service, Permissions::all($this->createStub(PermissionResolver::class)))->onPublishVersion(new PublishVersionEvent($content, $content->getVersionInfo(), []));

        self::assertSame('Group(page12)', $this->outline());
    }

    public function testATranslationOtherThanTheMainLanguageChangesNothing(): void
    {
        $this->publish($this->content([new Placement(null, $this->menu, $this->group, 0)]), [], ['fre-FR']);

        self::assertSame('Group', $this->outline());

        $this->publish($this->content([new Placement(null, $this->menu, $this->group, 0)]), [], ['eng-GB', 'fre-FR']);

        self::assertSame('Group(page12)', $this->outline());
    }

    public function testATranslationVersionIsReadInTheMainLanguageNotInItsOwn(): void
    {
        // The version was made for fre-FR (its initial language); the translation carries a value of its own (menu 999) that must not count.
        $this->publish($this->content([new Placement(null, $this->menu, $this->group, 0)], 'fre-FR'), [], ['eng-GB', 'fre-FR']);

        self::assertSame('Group(page12)', $this->outline());
    }

    public function testAContentWithoutAnyPlacementTouchesNoMenu(): void
    {
        $version = $this->service->loadTree($this->menu)->version;

        $this->publish($this->content([]));

        self::assertSame($version, $this->service->loadTree($this->menu)->version);
    }

    public function testAFailureNeverReachesThePublish(): void
    {
        $content = $this->createStub(Content::class);
        $content->method('getVersionInfo')->willThrowException(new RuntimeException('broken'));

        (new ContentPublishSubscriberFactory())($this->createStub(ContentService::class), $this->service, Permissions::all($this->createStub(PermissionResolver::class)))->onPublishVersion(new PublishVersionEvent($content, $this->content([])->getVersionInfo(), []));

        $this->expectNotToPerformAssertions();
    }

    private function deleteSubscriber(): ContentDeleteSubscriber
    {
        return new ContentDeleteSubscriber(new PlacementSynchronizer($this->service, new PlacementPlanner(), new FixedAffectedMenus([$this->menu]), new NullLogger(), Permissions::all($this->createStub(PermissionResolver::class))), new NullLogger());
    }

    private function placed(): void
    {
        $this->publish($this->content([new Placement(null, $this->menu, $this->group, 0)]));
        self::assertSame('Group(page12)', $this->outline());
    }

    public function testADeletedContentLeavesTheMenus(): void
    {
        $this->placed();

        $this->deleteSubscriber()->onDeleteContent(new DeleteContentEvent([], new ContentInfo(['id' => self::CONTENT])));

        self::assertSame('Group', $this->outline());
    }

    public function testATrashItemDeletedForGoodLeavesTheMenusButOneWhoseContentLivesOnDoesNot(): void
    {
        $this->placed();
        $kept = new TrashItemDeleteResult(['contentId' => self::CONTENT, 'contentRemoved' => false]);
        $this->deleteSubscriber()->onDeleteTrashItem(new DeleteTrashItemEvent($kept, $this->createStub(TrashItem::class)));
        self::assertSame('Group(page12)', $this->outline(), 'the content still has another location');

        $gone = new TrashItemDeleteResult(['contentId' => self::CONTENT, 'contentRemoved' => true]);
        $this->deleteSubscriber()->onDeleteTrashItem(new DeleteTrashItemEvent($gone, $this->createStub(TrashItem::class)));

        self::assertSame('Group', $this->outline());
    }

    public function testEmptyingTheTrashLeavesTheMenusOfEveryContentRemoved(): void
    {
        $this->placed();
        $list = new TrashItemDeleteResultList(['items' => [new TrashItemDeleteResult(['contentId' => 77, 'contentRemoved' => true]), new TrashItemDeleteResult(['contentId' => self::CONTENT, 'contentRemoved' => true])]]);

        $this->deleteSubscriber()->onEmptyTrash(new EmptyTrashEvent($list));

        self::assertSame('Group', $this->outline());
    }

    public function testAFailureNeverReachesTheDelete(): void
    {
        $menus = $this->createStub(\Masilia\Contracts\IbexaMenus\MenuService::class);
        $menus->method('loadTree')->willThrowException(new Error('broken'));
        $subscriber = new ContentDeleteSubscriber(new PlacementSynchronizer($menus, new PlacementPlanner(), new FixedAffectedMenus([$this->menu]), new NullLogger(), Permissions::all($this->createStub(PermissionResolver::class))), new NullLogger());

        $subscriber->onDeleteContent(new DeleteContentEvent([], new ContentInfo(['id' => self::CONTENT])));

        $this->expectNotToPerformAssertions();
    }
}

/** @internal builds the publish subscriber over a content service and a menu service */
final class ContentPublishSubscriberFactory
{
    public function __invoke(ContentService $contents, DoctrineMenuService $menus, MenuAccess $access): ContentPublishSubscriber
    {
        return new ContentPublishSubscriber(
            new FieldPlacements($contents),
            new PlacementSynchronizer($menus, new PlacementPlanner(), new FixedAffectedMenus([]), new NullLogger(), $access),
            new NullLogger(),
        );
    }
}
