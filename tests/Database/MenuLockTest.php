<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Database;

use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\Contracts\IbexaMenus\Value\MenuDraft;
use Masilia\IbexaMenus\Persistence\DoctrineMenuRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Two saves of one menu take turns, against a real MariaDB: the second reads what the first wrote, so it is refused instead of overwriting it.
 */
#[Group('mariadb')]
final class MenuLockTest extends TestCase
{
    private string $url;

    protected function setUp(): void
    {
        $this->url = Database::url() ?? self::markTestSkipped('MENUS_TEST_DATABASE_URL is not set: these tests need a throw-away MariaDB.');
        Database::freshSchema(Database::entities(Database::connection($this->url)));
    }

    /** @return array{0: int, 1: string} the id of a menu with one item, and its version */
    private function menu(): array
    {
        $service = Database::service(Database::entities(Database::connection($this->url)));
        $menu = $service->createMenu(new MenuDraft('Main', 'main', 62));
        $version = $service->loadTree($menu->id)->version;
        $saved = $service->saveTree($menu->id, [new ItemDraft(ItemKind::Link, LocalizedText::of(['eng-GB' => 'Home']), LocalizedText::of(['eng-GB' => '/']))], $version);

        return [$menu->id, $saved->tree->version];
    }

    public function testASaveWaitsForTheRowThatAnotherSessionHolds(): void
    {
        [$id, $version] = $this->menu();

        $holder = Database::connection($this->url);
        $holder->beginTransaction();
        (new DoctrineMenuRepository(Database::entities($holder)))->menuForUpdate($id);

        $waiter = Database::connection($this->url);
        $waiter->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');

        // A save that does not wait for the lock goes through and the test fails here: two saves could both pass the version check.
        $this->expectException(LockWaitTimeoutException::class);

        try {
            Database::service(Database::entities($waiter))->saveTree($id, [], $version);
        } finally {
            $holder->rollBack();
        }
    }

    public function testTheSecondSaveReadsWhatTheFirstWroteAndIsRefused(): void
    {
        [$id, $version] = $this->menu();

        $holder = Database::connection($this->url);
        $holder->beginTransaction();
        (new DoctrineMenuRepository(Database::entities($holder)))->menuForUpdate($id);

        // The second editor, in a process of its own, started from the same version: it has to wait for the row.
        $started = microtime(true);
        $process = proc_open(
            [\PHP_BINARY, __DIR__.'/save_with_old_version.php', (string) $id, $version],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            ['MENUS_TEST_DATABASE_URL' => $this->url] + getenv(),
        );
        self::assertIsResource($process);
        sleep(2);

        // The first editor saves: the name of the only item changes, and the transaction ends.
        $holder->executeStatement("UPDATE menu_manager_menu_item SET name = '{\"eng-GB\":\"Changed by the first\"}' WHERE menu_id = ?", [$id]);
        $holder->commit();

        $answer = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        proc_close($process);

        self::assertSame('conflict', $answer, 'The second save read the old rows and went through. '.$errors);
        self::assertGreaterThanOrEqual(2.0, microtime(true) - $started, 'The second save did not wait for the first.');
        self::assertStringContainsString('Changed by the first', (string) $holder->fetchOne('SELECT name FROM menu_manager_menu_item WHERE menu_id = ?', [$id]));
    }
}
