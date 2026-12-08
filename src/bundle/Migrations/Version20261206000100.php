<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMenus\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Brings the tables of the menus to what this package needs, whatever they are now (new, or filled by the menu manager of Novactive, or
 * by SQL): the content of a content item in a column that is indexed, a remote id on every row and unique, one menu of a type per site,
 * a tree index, and no item without a menu. It is safe to run twice: each step looks at the table first.
 *
 * It stops before it changes anything when the data cannot take the unique keys, and says which rows.
 *
 * @internal
 */
final class Version20261206000100 extends AbstractMigration
{
    private const string MENU = 'menu_manager_menu';

    private const string ITEM = 'menu_manager_menu_item';

    /** The index that Doctrine made for the foreign key on menu_id: the tree index (menu_id first) serves it, so it is redundant. */
    private const string FOREIGN_KEY_INDEX = 'IDX_B041CA1ACCD7E912';

    /** @var list<array{string, string, string}> table, index, columns: what the package adds */
    private const array INDEXES = [
        [self::MENU, 'menu_manager_menu_remote_id_uq', 'UNIQUE|remote_id'],
        [self::MENU, 'menu_manager_menu_type_root_uq', 'UNIQUE|type, root_location_id'],
        [self::ITEM, 'menu_manager_menu_item_remote_id_uq', 'UNIQUE|remote_id'],
        [self::ITEM, 'menu_manager_menu_item_content_id_idx', '|content_id'],
        [self::ITEM, 'menu_manager_menu_item_tree_idx', '|menu_id, parent_id, position'],
    ];

    /** Changing the structure of a table is committed by the server as it goes: there is nothing to roll back. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function getDescription(): string
    {
        return 'Menus: content_id (indexed), unique remote ids, one menu of a type per site, tree index, menu_id not null.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'The tables of the menus are changed for MySQL / MariaDB.');
        $this->refuseWhatTheKeysCannotTake();

        // A row without remote id gets one (the id and a UUID make it unique, whatever the rows around it).
        $this->addSql("UPDATE menu_manager_menu SET remote_id = MD5(CONCAT('menu-', id, '-', UUID())) WHERE remote_id IS NULL OR remote_id = ''");
        $this->addSql("UPDATE menu_manager_menu_item SET remote_id = MD5(CONCAT('menu-item-', id, '-', UUID())) WHERE remote_id IS NULL OR remote_id = ''");

        // The content of a content item, where it can be searched: it was only in url ("content:12"), which is a text column.
        if (!$this->hasColumn(self::ITEM, 'content_id')) {
            $this->addSql('ALTER TABLE menu_manager_menu_item ADD content_id INT DEFAULT NULL AFTER url');
        }
        $this->addSql("UPDATE menu_manager_menu_item SET content_id = CAST(SUBSTRING(url, 9) AS UNSIGNED) WHERE type = 'contentmenuitem' AND content_id IS NULL AND url REGEXP '^content:[0-9]+$'");

        foreach (self::INDEXES as [$table, $index, $definition]) {
            if (!$this->hasIndex($table, $index)) {
                [$kind, $columns] = explode('|', $definition);
                $this->addSql(sprintf('CREATE %sINDEX %s ON %s (%s)', $kind === 'UNIQUE' ? 'UNIQUE ' : '', $index, $table, $columns));
            }
        }

        // The foreign key on menu_id is served by the tree index, which starts with it.
        if ($this->hasIndex(self::ITEM, self::FOREIGN_KEY_INDEX)) {
            $this->addSql(sprintf('DROP INDEX %s ON %s', self::FOREIGN_KEY_INDEX, self::ITEM));
        }

        if ($this->isNullable(self::ITEM, 'menu_id')) {
            $this->changeMenuId('INT NOT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'The tables of the menus are changed for MySQL / MariaDB.');

        if (!$this->isNullable(self::ITEM, 'menu_id')) {
            $this->changeMenuId('INT DEFAULT NULL');
        }
        // The index of the foreign key comes back before the tree index goes.
        if (!$this->hasIndex(self::ITEM, self::FOREIGN_KEY_INDEX)) {
            $this->addSql(sprintf('CREATE INDEX %s ON %s (menu_id)', self::FOREIGN_KEY_INDEX, self::ITEM));
        }
        foreach (array_reverse(self::INDEXES) as [$table, $index]) {
            if ($this->hasIndex($table, $index)) {
                $this->addSql(sprintf('DROP INDEX %s ON %s', $index, $table));
            }
        }
        if ($this->hasColumn(self::ITEM, 'content_id')) {
            $this->addSql('ALTER TABLE menu_manager_menu_item DROP COLUMN content_id');
        }
    }

    /**
     * What the unique keys and the foreign key would refuse is found now, with the rows, instead of failing in the middle of the changes.
     */
    private function refuseWhatTheKeysCannotTake(): void
    {
        $problems = [];

        foreach ([self::MENU, self::ITEM] as $table) {
            $remoteIds = $this->connection->fetchFirstColumn(sprintf("SELECT remote_id FROM %s WHERE remote_id IS NOT NULL AND remote_id <> '' GROUP BY remote_id HAVING COUNT(*) > 1", $table));
            if ($remoteIds !== []) {
                $problems[] = sprintf('%s: remote ids used by several rows: %s.', $table, implode(', ', array_map(strval(...), $remoteIds)));
            }
        }

        $sites = $this->connection->fetchAllAssociative('SELECT type, root_location_id, GROUP_CONCAT(id) AS ids FROM menu_manager_menu WHERE type IS NOT NULL AND root_location_id IS NOT NULL GROUP BY type, root_location_id HAVING COUNT(*) > 1');
        foreach ($sites as $site) {
            $problems[] = sprintf('menu_manager_menu: several menus (ids %s) have the type "%s" for the root location %s: a site has one menu of each type.', $site['ids'], $site['type'], $site['root_location_id']);
        }

        $orphans = $this->connection->fetchFirstColumn('SELECT id FROM menu_manager_menu_item WHERE menu_id IS NULL');
        if ($orphans !== []) {
            $problems[] = sprintf('menu_manager_menu_item: items without a menu (ids %s).', implode(', ', array_map(strval(...), $orphans)));
        }

        $kinds = $this->connection->fetchAllAssociative("SELECT id, type FROM menu_manager_menu_item WHERE type NOT IN ('menuitem', 'contentmenuitem', 'containermenuitem')");
        foreach ($kinds as $kind) {
            $problems[] = sprintf('menu_manager_menu_item: item %s has the unknown type "%s".', $kind['id'], $kind['type']);
        }

        $this->abortIf($problems !== [], "The menus cannot be brought to the new tables until this is fixed (nothing was changed):\n- ".implode("\n- ", $problems));
    }

    /** The foreign key is let go of while the column changes (the server refuses to change a column of a foreign key), and put back as it was. */
    private function changeMenuId(string $definition): void
    {
        $foreignKey = $this->connection->fetchOne(
            'SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? AND REFERENCED_TABLE_NAME = ?',
            [self::ITEM, 'menu_id', self::MENU],
        );

        if (\is_string($foreignKey)) {
            $this->addSql(sprintf('ALTER TABLE %s DROP FOREIGN KEY `%s`', self::ITEM, str_replace('`', '``', $foreignKey)));
        }
        $this->addSql(sprintf('ALTER TABLE %s MODIFY menu_id %s', self::ITEM, $definition));
        if (\is_string($foreignKey)) {
            $this->addSql(sprintf('ALTER TABLE %s ADD CONSTRAINT `%s` FOREIGN KEY (menu_id) REFERENCES %s (id)', self::ITEM, str_replace('`', '``', $foreignKey), self::MENU));
        }
    }

    private function hasColumn(string $table, string $column): bool
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]) > 0;
    }

    private function isNullable(string $table, string $column): bool
    {
        return $this->connection->fetchOne('SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]) === 'YES';
    }

    private function hasIndex(string $table, string $index): bool
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?', [$table, $index]) > 0;
    }
}
