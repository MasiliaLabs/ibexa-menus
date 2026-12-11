<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\History;

use Masilia\Contracts\IbexaMenus\Exception\MenuNotFound;
use Masilia\Contracts\IbexaMenus\Exception\VersionConflict;
use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\Contracts\IbexaMenus\Value\MenuDraft;
use Masilia\IbexaMenus\History\MenuHistory;
use Masilia\IbexaMenus\History\RepositoryRevisionRecorder;
use Masilia\IbexaMenus\History\RevisionNotFound;
use Masilia\IbexaMenus\Persistence\DoctrineMenuService;
use Masilia\IbexaMenus\Tests\Support\FixedHistorySettings;
use Masilia\IbexaMenus\Tests\Support\FixedLanguages;
use Masilia\IbexaMenus\Tests\Support\FixedRevisionAuthors;
use Masilia\IbexaMenus\Tests\Support\InMemoryMenuRepository;
use Masilia\IbexaMenus\Tests\Support\Installation;
use Masilia\IbexaMenus\Tests\Support\RecordingInvalidator;
use PHPUnit\Framework\TestCase;

final class MenuHistoryTest extends TestCase
{
    private InMemoryMenuRepository $repository;
    private DoctrineMenuService $service;
    private FixedRevisionAuthors $authors;
    private MenuHistory $history;
    private int $menuId;

    protected function setUp(): void
    {
        $this->repository = new InMemoryMenuRepository();
        $this->authors = new FixedRevisionAuthors(14);
        $this->service = new DoctrineMenuService(
            $this->repository,
            new FixedLanguages(),
            new RecordingInvalidator($this->repository),
            Installation::scopes(),
            new RepositoryRevisionRecorder($this->repository, new FixedHistorySettings(20), $this->authors),
        );
        $this->history = new MenuHistory($this->service, $this->repository, $this->authors);
        $this->menuId = $this->service->createMenu(new MenuDraft('Main', 'main', null, null, 'site_group'))->id;
    }

    private function link(string $name, ?int $id = null, ?string $remoteId = null, array $children = []): ItemDraft
    {
        return new ItemDraft(ItemKind::Link, LocalizedText::of(['eng-GB' => $name]), LocalizedText::of(['eng-GB' => '/'.strtolower($name)]), id: $id, key: $id === null ? 'k'.$name : null, remoteId: $remoteId, children: $children);
    }

    /** @param list<ItemDraft> $items */
    private function save(array $items, ?MenuDraft $header = null): void
    {
        $this->service->saveTree($this->menuId, $items, $this->service->loadTree($this->menuId)->version, $header);
    }

    /** @return list<Item> */
    private function items(): array
    {
        return $this->service->loadTree($this->menuId)->items;
    }

    /** The names of the items as a line: "Home,Group[Docs]". */
    private function outline(?array $items = null): string
    {
        return implode(',', array_map(fn (Item $item): string => (string) $item->name->get('eng-GB').($item->children === [] ? '' : '['.$this->outline($item->children).']'), $items ?? $this->items()));
    }

    /** Three saves: Home; Home and Docs; Home, Docs and a Group holding News. */
    private function threeSaves(): void
    {
        $this->save([$this->link('Home')]);
        $this->save([$this->link('Home', $this->items()[0]->id), $this->link('Docs')]);
        $items = $this->items();
        $this->save([$this->link('Home', $items[0]->id), $this->link('Docs', $items[1]->id), $this->link('Group', children: [$this->link('News')])]);
    }

    public function testTheRevisionsComeNewestFirstWithWhoAndWhatAndTheCurrentOneIsMarked(): void
    {
        $this->save([$this->link('Home')]);
        $this->authors->current = 15;
        $this->save([$this->link('Home', $this->items()[0]->id), $this->link('Docs')]);

        $revisions = $this->history->revisions($this->menuId);

        self::assertCount(3, $revisions);
        self::assertSame([15, 14, null], array_column($revisions, 'userId'));
        self::assertSame(['Editor Eve', 'Editor Edith', null], array_column($revisions, 'userName'));
        self::assertSame([false, false, true], array_column($revisions, 'baseline'));
        self::assertSame([true, false, false], array_column($revisions, 'current'), 'the menu is in the state of the newest revision');
        self::assertSame(1, $revisions[0]->summary['added']);
    }

    public function testAUserThatIsGoneHasNoNameButKeepsItsNumber(): void
    {
        $this->authors->current = 99;
        $this->save([$this->link('Home')]);

        $revision = $this->history->revisions($this->menuId)[0];

        self::assertSame([99, null], [$revision->userId, $revision->userName]);
    }

    public function testRestoringTheBaselineGivesTheMenuBackAsItWasBeforeTheHistory(): void
    {
        $this->threeSaves();
        $revisions = $this->history->revisions($this->menuId);
        $baseline = $revisions[array_key_last($revisions)];

        $this->history->restore($this->menuId, $baseline->id, $this->service->loadTree($this->menuId)->version);

        self::assertSame('', $this->outline());
    }

    public function testRestoringAnEarlierRevisionKeepsTheItemsThatAreStillThereWithTheirIds(): void
    {
        $this->save([$this->link('Home')]);
        $home = $this->items()[0]->id;
        $this->save([$this->link('Home', $home), $this->link('Docs')]);
        $this->save([$this->link('Home', $home), $this->link('Docs', $this->items()[1]->id), $this->link('Blog')]);
        $afterFirst = $this->history->revisions($this->menuId)[2];

        $this->history->restore($this->menuId, $afterFirst->id, $this->service->loadTree($this->menuId)->version);

        self::assertSame('Home', $this->outline());
        self::assertSame($home, $this->items()[0]->id, 'the item that was there all along is the same item');
    }

    public function testAnItemThatWasRemovedIsMadeAgainWithItsRemoteIdWhenNobodyHasItNow(): void
    {
        $this->save([$this->link('Home', remoteId: 'home-remote'), $this->link('Docs', remoteId: 'docs-remote')]);
        $this->save([$this->link('Home', $this->items()[0]->id)]);
        self::assertSame('Home', $this->outline());
        $withDocs = $this->history->revisions($this->menuId)[1];

        $this->history->restore($this->menuId, $withDocs->id, $this->service->loadTree($this->menuId)->version);

        self::assertSame('Home,Docs', $this->outline());
        self::assertSame('docs-remote', $this->items()[1]->remoteId, 'the stable identity of the item is back');
    }

    public function testARemoteIdThatAnotherItemHasNowIsLeftOutAndTheItemGetsANewOne(): void
    {
        $this->save([$this->link('Home'), $this->link('Docs', remoteId: 'docs-remote')]);
        $this->save([$this->link('Home', $this->items()[0]->id)]);
        $other = $this->service->createMenu(new MenuDraft('Footer', 'footer', null, null, 'mattcch_group'))->id;
        $this->service->saveTree($other, [$this->link('Legal', remoteId: 'docs-remote')], $this->service->loadTree($other)->version);
        $withDocs = $this->history->revisions($this->menuId)[1];

        $this->history->restore($this->menuId, $withDocs->id, $this->service->loadTree($this->menuId)->version);

        self::assertSame('Home,Docs', $this->outline());
        self::assertNotSame('docs-remote', $this->items()[1]->remoteId);
        self::assertNotSame('', $this->items()[1]->remoteId);
    }

    public function testChildrenAreRestoredUnderTheirParents(): void
    {
        $this->threeSaves();
        $revisions = $this->history->revisions($this->menuId);
        $latest = $revisions[0];
        $this->save([$this->link('Home', $this->items()[0]->id)]);

        $this->history->restore($this->menuId, $revisions[0]->id, $this->service->loadTree($this->menuId)->version);

        self::assertSame('Home,Docs,Group[News]', $this->outline());
        self::assertSame($latest->id, $revisions[0]->id);
    }

    public function testARestoreIsASaveLikeAnyOtherAndWritesItsOwnRevision(): void
    {
        $this->threeSaves();
        $before = \count($this->history->revisions($this->menuId));
        $this->authors->current = 15;
        $revisions = $this->history->revisions($this->menuId);

        $this->history->restore($this->menuId, $revisions[2]->id, $this->service->loadTree($this->menuId)->version);

        $after = $this->history->revisions($this->menuId);
        self::assertCount($before + 1, $after);
        self::assertSame(15, $after[0]->userId, 'the restore is the work of who restored');
        self::assertSame(2, $after[0]->summary['removed'] + $after[0]->summary['added'] - 1, 'it says what it changed: Docs and the group go (3 items: Docs, Group, News)');
    }

    public function testTheTextsComeBackInTheOrderOfTheLanguagesTheyWereStoredIn(): void
    {
        $this->save([new ItemDraft(ItemKind::Link, LocalizedText::of(['fre-FR' => 'Accueil', 'eng-GB' => 'Home']), LocalizedText::of(['eng-GB' => '/']), key: 'home')]);
        $id = $this->items()[0]->id;
        $this->save([$this->link('Home', $id)]);
        $withBoth = $this->history->revisions($this->menuId)[1];

        $this->history->restore($this->menuId, $withBoth->id, $this->service->loadTree($this->menuId)->version);

        self::assertSame(['fre-FR', 'eng-GB'], array_keys($this->items()[0]->name->toArray()), 'a restore gives back the bytes that were there, not a sorted copy');
    }

    public function testTheSettingsOfTheMenuAreNotRestored(): void
    {
        $this->save([$this->link('Home')]);
        $this->save([$this->link('Home', $this->items()[0]->id)], new MenuDraft('Renamed', 'main', null, null, 'site_group'));
        $baseline = $this->history->revisions($this->menuId);
        $baseline = $baseline[array_key_last($baseline)];

        $this->history->restore($this->menuId, $baseline->id, $this->service->loadTree($this->menuId)->version);

        self::assertSame('Renamed', $this->service->loadMenu($this->menuId)->name);
    }

    public function testARestoreOverAMenuThatChangedSinceIsRefusedAndChangesNothing(): void
    {
        $this->threeSaves();
        $revisions = $this->history->revisions($this->menuId);
        $stale = $this->service->loadTree($this->menuId)->version;
        $this->save([$this->link('Home', $this->items()[0]->id)]);
        $outline = $this->outline();

        try {
            $this->history->restore($this->menuId, $revisions[0]->id, $stale);
            self::fail('The menu changed after it was read.');
        } catch (VersionConflict) {
            self::assertSame($outline, $this->outline());
        }
    }

    public function testARevisionOfAnotherMenuOrOneThatDoesNotExistIsRefused(): void
    {
        $this->save([$this->link('Home')]);
        $other = $this->service->createMenu(new MenuDraft('Footer', 'footer', null, null, 'mattcch_group'))->id;
        $this->service->saveTree($other, [$this->link('Legal')], $this->service->loadTree($other)->version);
        $theirs = $this->history->revisions($other)[0]->id;
        $version = $this->service->loadTree($this->menuId)->version;

        foreach ([$theirs, 9999] as $revision) {
            try {
                $this->history->restore($this->menuId, $revision, $version);
                self::fail('A revision of another menu was restored.');
            } catch (RevisionNotFound) {
                self::assertSame('Home', $this->outline());
            }
        }
    }

    public function testAMenuThatDoesNotExistIsRefused(): void
    {
        $this->expectException(MenuNotFound::class);

        $this->history->revisions(9999);
    }
}
