<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMenus\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A menu belongs to a scope: a site (a siteaccess group), one siteaccess, or every site. The column `scope` holds its name; the menus that are
 * there already keep it empty and go on working through their root until `masilia:menus:check --fix` gives them their site.
 *
 * The key "one menu of a type per root" goes: a menu of a site and the menu of one of its siteaccesses have the same root. The key "one menu
 * of a type per scope" takes its place (a NULL scope is not held to it: the menus of before the scopes, and the menus of every site). It is
 * safe to run twice: each step looks at the table first.
 *
 * @internal
 */
final class Version20261210000000 extends AbstractMigration
{
    private const string MENU = 'menu_manager_menu';

    private const string ROOT_KEY = 'menu_manager_menu_type_root_uq';

    private const string SCOPE_KEY = 'menu_manager_menu_type_scope_uq';

    /** Changing the structure of a table is committed by the server as it goes: there is nothing to roll back. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function getDescription(): string
    {
        return 'Menus: the column scope (a site, a siteaccess, or every site), one menu of a type per scope instead of per root.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'The tables of the menus are changed for MySQL / MariaDB.');

        if (!$this->hasColumn(self::MENU, 'scope')) {
            $this->addSql('ALTER TABLE menu_manager_menu ADD scope VARCHAR(255) DEFAULT NULL AFTER root_location_id');
        }
        if (!$this->hasIndex(self::MENU, self::SCOPE_KEY)) {
            $this->addSql(sprintf('CREATE UNIQUE INDEX %s ON %s (type, scope)', self::SCOPE_KEY, self::MENU));
        }
        if ($this->hasIndex(self::MENU, self::ROOT_KEY)) {
            $this->addSql(sprintf('DROP INDEX %s ON %s', self::ROOT_KEY, self::MENU));
        }
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'The tables of the menus are changed for MySQL / MariaDB.');

        // The old key cannot take two menus of a type for one root: the menus of a site and of its siteaccesses have the same one.
        $clashes = $this->connection->fetchAllAssociative('SELECT type, root_location_id, GROUP_CONCAT(id) AS ids FROM menu_manager_menu WHERE type IS NOT NULL AND root_location_id IS NOT NULL GROUP BY type, root_location_id HAVING COUNT(*) > 1');
        $this->abortIf($clashes !== [], "The scopes cannot be removed until this is fixed (nothing was changed):\n- ".implode("\n- ", array_map(
            static fn (array $clash): string => sprintf('menus %s have the type "%s" for the root location %s: a menu of a type per root is what the old tables hold.', $clash['ids'], $clash['type'], $clash['root_location_id']),
            $clashes,
        )));

        if (!$this->hasIndex(self::MENU, self::ROOT_KEY)) {
            $this->addSql(sprintf('CREATE UNIQUE INDEX %s ON %s (type, root_location_id)', self::ROOT_KEY, self::MENU));
        }
        if ($this->hasIndex(self::MENU, self::SCOPE_KEY)) {
            $this->addSql(sprintf('DROP INDEX %s ON %s', self::SCOPE_KEY, self::MENU));
        }
        if ($this->hasColumn(self::MENU, 'scope')) {
            $this->addSql('ALTER TABLE menu_manager_menu DROP COLUMN scope');
        }
    }

    private function hasColumn(string $table, string $column): bool
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]) > 0;
    }

    private function hasIndex(string $table, string $index): bool
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?', [$table, $index]) > 0;
    }
}
