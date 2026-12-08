<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMenus\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The tables of the menus, for a database that does not have them: a project that ran the menu manager of Novactive has them already, with
 * its menus, and they are left as they are (the next migration brings them to what this package needs).
 *
 * @internal
 */
final class Version20261206000000 extends AbstractMigration
{
    /** A table that is created is created by the server, which commits as it goes: there is nothing to roll back. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function getDescription(): string
    {
        return 'Create menu_manager_menu and menu_manager_menu_item (the tables of the Novactive menu manager) when they do not exist yet.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'The tables of the menus are created for MySQL / MariaDB.');

        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS menu_manager_menu (
                id INT AUTO_INCREMENT NOT NULL,
                name VARCHAR(255) NOT NULL,
                root_location_id INT DEFAULT NULL,
                type VARCHAR(255) DEFAULT NULL,
                remote_id VARCHAR(255) DEFAULT NULL,
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS menu_manager_menu_item (
                id INT AUTO_INCREMENT NOT NULL,
                menu_id INT DEFAULT NULL,
                parent_id INT DEFAULT NULL,
                name VARCHAR(255) DEFAULT NULL,
                url LONGTEXT DEFAULT NULL,
                target VARCHAR(255) DEFAULT NULL,
                position INT NOT NULL,
                options LONGTEXT NOT NULL,
                remote_id VARCHAR(255) DEFAULT NULL,
                type VARCHAR(255) NOT NULL,
                INDEX IDX_B041CA1ACCD7E912 (menu_id),
                INDEX IDX_B041CA1A727ACA70 (parent_id),
                PRIMARY KEY(id),
                CONSTRAINT FK_B041CA1ACCD7E912 FOREIGN KEY (menu_id) REFERENCES menu_manager_menu (id),
                CONSTRAINT FK_B041CA1A727ACA70 FOREIGN KEY (parent_id) REFERENCES menu_manager_menu_item (id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
            SQL);
    }

    public function down(Schema $schema): void
    {
        // The tables may hold menus that were made before this package: they are never dropped by a migration.
        $this->warnIf(true, 'The tables menu_manager_menu and menu_manager_menu_item are kept: they may hold menus that existed before this package.');
    }
}
