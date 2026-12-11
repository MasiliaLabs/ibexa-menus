<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\History;

use DateTimeImmutable;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\Contracts\IbexaMenus\Value\MenuDraft;
use Masilia\IbexaMenus\History\RepositoryRevisionRecorder;
use Masilia\IbexaMenus\Persistence\DoctrineMenuService;
use Masilia\IbexaMenus\Tests\Support\FixedHistorySettings;
use Masilia\IbexaMenus\Tests\Support\FixedLanguages;
use Masilia\IbexaMenus\Tests\Support\FixedRevisionAuthors;
use Masilia\IbexaMenus\Tests\Support\InMemoryMenuRepository;
use Masilia\IbexaMenus\Tests\Support\Installation;
use Masilia\IbexaMenus\Tests\Support\RecordingInvalidator;
use PHPUnit\Framework\TestCase;

/** What a save writes to the history, in the same transaction, against the rules of the database kept in memory. */
final class RevisionRecordingTest extends TestCase
{
    private InMemoryMenuRepository $repository;
    private DoctrineMenuService $service;
    private FixedHistorySettings $settings;
    private FixedRevisionAuthors $authors;
    private int $menuId;

    protected function setUp(): void
    {
        $this->repository = new InMemoryMenuRepository();
        $this->settings = new FixedHistorySettings(20);
        $this->authors = new FixedRevisionAuthors(14);
        $this->service = new DoctrineMenuService(
            $this->repository,
            new FixedLanguages(),
            new RecordingInvalidator($this->repository),
            Installation::scopes(),
            new RepositoryRevisionRecorder($this->repository, $this->settings, $this->authors),
        );
        $this->menuId = $this->service->createMenu(new MenuDraft('Main', 'main', null, null, 'site_group'))->id;
    }

    private function link(string $name, ?int $id = null, ?string $key = null): ItemDraft
    {
        return new ItemDraft(ItemKind::Link, LocalizedText::of(['eng-GB' => $name]), LocalizedText::of(['eng-GB' => '/'.strtolower($name)]), id: $id, key: $key ?? ($id === null ? 'k'.$name : null));
    }

    /** @param list<ItemDraft> $items */
    private function save(array $items, ?MenuDraft $header = null): void
    {
        $this->service->saveTree($this->menuId, $items, $this->service->loadTree($this->menuId)->version, $header);
    }

    /** @return list<array{id: int, createdAt: DateTimeImmutable, userId: ?int, version: string, summary: string}> oldest first */
    private function rows(): array
    {
        $menu = $this->repository->menu($this->menuId) ?? self::fail('no menu');

        return array_reverse($this->repository->revisionRows($menu));
    }

    /** @return array<string, mixed> */
    private function summary(int $position): array
    {
        return json_decode($this->rows()[$position]['summary'], true, 512, \JSON_THROW_ON_ERROR);
    }

    public function testAMenuThatWasNeverSavedHasNoHistory(): void
    {
        self::assertSame([], $this->rows());
    }

    public function testTheFirstSaveWritesTheBaselineAndThenTheStateAfterWithWhoSavedItAndWhatChanged(): void
    {
        $this->save([$this->link('Home')]);

        $rows = $this->rows();
        self::assertCount(2, $rows);
        self::assertSame([null, 14], array_column($rows, 'userId'), 'the baseline was saved by nobody');
        self::assertSame(['added' => 0, 'removed' => 0, 'moved' => 0, 'changed' => 0, 'header' => false], $this->summary(0));
        self::assertSame(['added' => 1, 'removed' => 0, 'moved' => 0, 'changed' => 0, 'header' => false], $this->summary(1));
        self::assertSame($this->service->loadTree($this->menuId)->version, $rows[1]['version'], 'the revision is the version that a later save has to start from');

        $menu = $this->repository->menu($this->menuId) ?? self::fail();
        $baseline = $this->repository->revision($rows[0]['id']) ?? self::fail();
        $latest = $this->repository->revision($rows[1]['id']) ?? self::fail();
        self::assertSame('[]', $baseline->tree(), 'before the first save the menu had no item');
        self::assertSame('Home', json_decode($latest->tree(), true)[0]['name']['eng-GB']);
        self::assertSame(['name' => 'Main', 'type' => 'main', 'scope' => 'site_group'], json_decode($latest->header(), true));
        self::assertSame($menu, $latest->menu());
    }

    public function testTheRevisionIsWrittenInsideTheTransactionOfTheSave(): void
    {
        $this->repository->log = [];

        $this->save([$this->link('Home')]);

        $log = $this->repository->log;
        $begin = array_search('begin', $log, true);
        $commit = array_search('commit', $log, true);
        $revisions = array_keys(array_filter($log, static fn (string $entry): bool => str_starts_with($entry, 'revision:')));
        self::assertCount(2, $revisions);
        self::assertTrue($begin < $revisions[0] && $revisions[1] < $commit, 'the history is written with the save: if it fails, the save does not happen');
    }

    public function testASecondSaveAddsOneRevisionAndNoSecondBaseline(): void
    {
        $this->save([$this->link('Home')]);
        $tree = $this->service->loadTree($this->menuId)->items;
        $this->authors->current = 15;

        $this->save([$this->link('Home', $tree[0]->id), $this->link('Docs')]);

        self::assertSame([null, 14, 15], array_column($this->rows(), 'userId'));
        self::assertSame(1, $this->summary(2)['added']);
    }

    public function testASaveThatChangesNothingWritesNothing(): void
    {
        $this->save([$this->link('Home')]);
        $tree = $this->service->loadTree($this->menuId)->items;

        $this->save([$this->link('Home', $tree[0]->id)]);

        self::assertCount(2, $this->rows());
    }

    public function testAChangeOfTheSettingsAloneIsRecordedWithTheHeaderAfter(): void
    {
        $this->save([$this->link('Home')]);
        $tree = $this->service->loadTree($this->menuId)->items;

        $this->save([$this->link('Home', $tree[0]->id)], new MenuDraft('Main menu', 'main', null, null, 'site_group'));

        self::assertCount(3, $this->rows());
        self::assertTrue($this->summary(2)['header']);
        self::assertSame(['name' => 'Main menu', 'type' => 'main', 'scope' => 'site_group'], json_decode(($this->repository->revision($this->rows()[2]['id']) ?? self::fail())->header(), true));
    }

    public function testOnlyTheLastRevisionsAreKeptAndTheOldestGoFirst(): void
    {
        $this->settings->size = 3;
        $this->save([$this->link('A')]);
        $this->save([$this->link('A', $this->service->loadTree($this->menuId)->items[0]->id), $this->link('B')]);
        $this->save([$this->link('A', $this->service->loadTree($this->menuId)->items[0]->id), $this->link('B', $this->service->loadTree($this->menuId)->items[1]->id), $this->link('C')]);

        $rows = $this->rows();
        self::assertCount(3, $rows, 'the baseline and the first save were pruned');
        self::assertSame([14, 14, 14], array_column($rows, 'userId'));
        self::assertSame($this->service->loadTree($this->menuId)->version, $rows[2]['version']);
    }

    public function testASizeOfZeroKeepsNoHistoryAtAll(): void
    {
        $this->settings->size = 0;

        $this->save([$this->link('Home')]);

        self::assertSame([], $this->rows());
    }

    public function testRemovingTheMenuRemovesItsHistory(): void
    {
        $this->save([$this->link('Home')]);
        $other = $this->service->createMenu(new MenuDraft('Footer', 'footer', null, null, 'mattcch_group'))->id;
        $this->service->saveTree($other, [$this->link('Legal')], $this->service->loadTree($other)->version);

        $this->service->deleteMenu($this->menuId);

        $menu = $this->repository->menu($other) ?? self::fail();
        self::assertCount(2, $this->repository->revisionRows($menu), 'the history of the other menu is untouched');
        self::assertNull($this->repository->menu($this->menuId));
    }
}
