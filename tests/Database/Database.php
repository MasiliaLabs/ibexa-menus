<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Database;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Masilia\IbexaMenus\Cache\MenuCacheInvalidator;
use Masilia\IbexaMenus\History\NoRevisions;
use Masilia\IbexaMenus\History\RevisionRecorder;
use Masilia\IbexaMenus\Persistence\DoctrineMenuRepository;
use Masilia\IbexaMenus\Persistence\DoctrineMenuService;
use Masilia\IbexaMenus\Tests\Support\FixedLanguages;
use Masilia\IbexaMenus\Tests\Support\Installation;
use PDO;
use Psr\Log\NullLogger;

/**
 * What the tests that run against a real MariaDB (group `mariadb`) share. The database is the one of `MENUS_TEST_DATABASE_URL`
 * (`mysql://user:password@host:3306/database`): **a throw-away one**, its tables are dropped and created again.
 *
 * @internal
 */
final class Database
{
    public static function url(): ?string
    {
        $url = getenv('MENUS_TEST_DATABASE_URL');

        return \is_string($url) && $url !== '' ? $url : null;
    }

    /** A new connection: two of them are two sessions of the server, which is what a lock needs to be seen. */
    public static function connection(string $url): Connection
    {
        return DriverManager::getConnection(['url' => $url, 'driverOptions' => [PDO::ATTR_EMULATE_PREPARES => false]]);
    }

    public static function entities(Connection $connection): EntityManager
    {
        $config = ORMSetup::createAttributeMetadataConfiguration([__DIR__.'/../../src/lib/Persistence/Entity'], true);

        return new EntityManager($connection, $config);
    }

    public static function service(EntityManager $entities, ?RevisionRecorder $history = null): DoctrineMenuService
    {
        return new DoctrineMenuService(new DoctrineMenuRepository($entities), new FixedLanguages(), new class implements MenuCacheInvalidator {
            public function menuChanged(int $menuId): void
            {
            }

            public function menusChanged(): void
            {
            }
        }, Installation::scopes(), $history ?? new NoRevisions());
    }

    /** The tables of the entities, empty, as a fresh install of the package would have them. */
    public static function freshSchema(EntityManager $entities): void
    {
        $tool = new SchemaTool($entities);
        $metadata = $entities->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    /**
     * Runs a migration of the package on a connection, the way the migrations command does: what it asks for is executed in the order it was
     * asked. A migration that aborts throws, as it would there.
     *
     * @param class-string<AbstractMigration> $migration
     */
    public static function migrate(Connection $connection, string $migration, string $direction = 'up'): void
    {
        $instance = new $migration($connection, new NullLogger());
        $direction === 'up' ? $instance->up(new Schema()) : $instance->down(new Schema());

        foreach ($instance->getSql() as $query) {
            $connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }
    }

    public static function hasIndex(Connection $connection, string $table, string $index): bool
    {
        return (int) $connection->fetchOne('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?', [$table, $index]) > 0;
    }

    public static function hasColumn(Connection $connection, string $table, string $column): bool
    {
        return (int) $connection->fetchOne('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]) > 0;
    }

    /** Nothing of the menus in the database: not even the tables. */
    public static function empty(Connection $connection): void
    {
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['menu_manager_menu_revision', 'menu_manager_menu_item', 'menu_manager_menu'] as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table);
        }
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
    }
}
