<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMenus\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The history of the menus: one row for each state a menu was saved in, with the tree as JSON. The key to the menu cascades, so the history
 * of a menu goes when the menu does (by the console, or by the Novactive bundle after a rollback). It is safe to run twice.
 *
 * @internal
 */
final class Version20261210000200 extends AbstractMigration
{
    /** Changing the structure of a table is committed by the server as it goes: there is nothing to roll back. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function getDescription(): string
    {
        return 'Menus: the table of the revisions (the history of each menu, to see what changed and to restore).';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'The tables of the menus are changed for MySQL / MariaDB.');

        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS menu_manager_menu_revision (
                id INT AUTO_INCREMENT NOT NULL,
                menu_id INT NOT NULL,
                created_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
                user_id INT DEFAULT NULL,
                version VARCHAR(40) NOT NULL,
                summary LONGTEXT NOT NULL,
                header LONGTEXT NOT NULL,
                tree LONGTEXT NOT NULL,
                INDEX menu_manager_menu_revision_menu_idx (menu_id, id),
                PRIMARY KEY(id),
                CONSTRAINT FK_46821EA1CCD7E912 FOREIGN KEY (menu_id) REFERENCES menu_manager_menu (id) ON DELETE CASCADE
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'The tables of the menus are changed for MySQL / MariaDB.');

        $this->addSql('DROP TABLE IF EXISTS menu_manager_menu_revision');
    }
}
