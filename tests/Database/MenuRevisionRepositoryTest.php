<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Database;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManager;
use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\Contracts\IbexaMenus\Value\MenuDraft;
use Masilia\IbexaMenus\History\RepositoryRevisionRecorder;
use Masilia\IbexaMenus\Persistence\DoctrineMenuRepository;
use Masilia\IbexaMenus\Tests\Support\FixedHistorySettings;
use Masilia\IbexaMenus\Tests\Support\FixedRevisionAuthors;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/** The history of a menu written and read through Doctrine, against a real MariaDB. */
#[Group('mariadb')]
final class MenuRevisionRepositoryTest extends TestCase
{
    private Connection $db;
    private EntityManager $entities;
    private MenuService $service;
    private FixedHistorySettings $settings;

    protected function setUp(): void
    {
        $url = Database::url() ?? self::markTestSkipped('MENUS_TEST_DATABASE_URL is not set: these tests need a throw-away MariaDB.');
        $this->db = Database::connection($url);
        $this->entities = Database::entities($this->db);
        Database::freshSchema($this->entities);
        $this->settings = new FixedHistorySettings(3);
        $this->service = Database::service($this->entities, new RepositoryRevisionRecorder(new DoctrineMenuRepository($this->entities), $this->settings, new FixedRevisionAuthors(14)));
    }

    private function link(string $name, ?int $id = null): ItemDraft
    {
        return new ItemDraft(ItemKind::Link, LocalizedText::of(['eng-GB' => $name]), LocalizedText::of(['eng-GB' => '/'.strtolower($name)]), id: $id, key: $id === null ? 'k'.$name : null);
    }

    private function menu(string $type = 'main', string $scope = 'site_group'): int
    {
        return $this->service->createMenu(new MenuDraft('Menu '.$type, $type, null, null, $scope))->id;
    }

    /** @return list<int> the ids of the items of the menu, in order */
    private function itemIds(int $menuId): array
    {
        return array_map(static fn ($item): int => $item->id, $this->service->loadTree($menuId)->items);
    }

    /** @param list<string> $names the items to have in the menu, the ones that exist keep their place */
    private function saveNames(int $menuId, array $names): void
    {
        $existing = [];
        foreach ($this->service->loadTree($menuId)->items as $item) {
            $existing[$item->name->get('eng-GB')] = $item->id;
        }
        $this->service->saveTree($menuId, array_map(fn (string $name): ItemDraft => $this->link($name, $existing[$name] ?? null), $names), $this->service->loadTree($menuId)->version);
    }

    /** @return list<array<string, mixed>> oldest first */
    private function revisions(int $menuId): array
    {
        return $this->db->fetchAllAssociative('SELECT id, user_id, version, summary, header, tree FROM menu_manager_menu_revision WHERE menu_id = ? ORDER BY id', [$menuId]);
    }

    public function testTheFirstSaveWritesTheBaselineAndTheStateAfterThroughDoctrine(): void
    {
        $menu = $this->menu();

        $this->saveNames($menu, ['Home']);

        $rows = $this->revisions($menu);
        self::assertCount(2, $rows);
        self::assertSame([null, 14], array_map(static fn (array $row): ?int => $row['user_id'] === null ? null : (int) $row['user_id'], $rows));
        self::assertSame('[]', $rows[0]['tree']);
        self::assertSame('Home', json_decode((string) $rows[1]['tree'], true)[0]['name']['eng-GB']);
        self::assertSame($this->service->loadTree($menu)->version, $rows[1]['version']);
        self::assertSame(1, json_decode((string) $rows[1]['summary'], true)['added']);
    }

    public function testOnlyTheLastRevisionsAreKeptAndTheOthersOfTheMenuAreNotTouched(): void
    {
        $menu = $this->menu();
        $other = $this->menu('footer', 'mattcch_group');
        $this->saveNames($other, ['Legal']);

        foreach ([['A'], ['A', 'B'], ['A', 'B', 'C'], ['A', 'B', 'C', 'D']] as $names) {
            $this->saveNames($menu, $names);
        }

        $rows = $this->revisions($menu);
        self::assertCount(3, $rows, 'the size is 3');
        self::assertSame(4, \count(json_decode((string) $rows[2]['tree'], true)), 'the newest is the state after the last save');
        self::assertCount(2, $this->revisions($other), 'the history of the other menu is untouched');
    }

    public function testTheRowsOfTheListComeNewestFirstWithoutTheirTrees(): void
    {
        $menu = $this->menu();
        $this->saveNames($menu, ['A']);
        $this->saveNames($menu, ['A', 'B']);

        $rows = (new DoctrineMenuRepository($this->entities))->revisionRows($this->entities->getRepository(\Masilia\IbexaMenus\Persistence\Entity\Menu::class)->find($menu) ?? self::fail());

        self::assertCount(3, $rows);
        self::assertSame([null, 14, 14], array_reverse(array_column($rows, 'userId')));
        self::assertGreaterThan($rows[1]['id'], $rows[0]['id'], 'newest first');
        self::assertInstanceOf(DateTimeImmutable::class, $rows[0]['createdAt']);
        self::assertArrayNotHasKey('tree', $rows[0], 'a list does not carry the trees');
        self::assertSame(1, json_decode($rows[0]['summary'], true)['added'], 'the summary of the last save: one item added');
    }

    public function testRemovingTheMenuRemovesItsRevisions(): void
    {
        $menu = $this->menu();
        $other = $this->menu('footer', 'mattcch_group');
        $this->saveNames($menu, ['A']);
        $this->saveNames($other, ['B']);

        $this->service->deleteMenu($menu);

        self::assertSame([], $this->revisions($menu));
        self::assertCount(2, $this->revisions($other));
    }

    public function testASizeOfZeroWritesNothing(): void
    {
        $this->settings->size = 0;
        $menu = $this->menu();

        $this->saveNames($menu, ['A']);

        self::assertSame([], $this->revisions($menu));
    }
}
