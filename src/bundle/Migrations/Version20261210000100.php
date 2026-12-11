<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMenus\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The name of an item is a TEXT. It holds the names in all the languages as JSON, and a varchar(255) did not leave room for three languages
 * of a long title. Each language may now have 255 characters (the planner checks it). It is safe to run twice: the column is looked at first.
 *
 * @internal
 */
final class Version20261210000100 extends AbstractMigration
{
    private const string ITEM = 'menu_manager_menu_item';

    /** Changing the structure of a table is committed by the server as it goes: there is nothing to roll back. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function getDescription(): string
    {
        return 'Menu items: the column name is a TEXT (the names in all the languages, as JSON).';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'The tables of the menus are changed for MySQL / MariaDB.');

        if ($this->typeOfName() !== 'text') {
            $this->addSql('ALTER TABLE menu_manager_menu_item MODIFY name TEXT DEFAULT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'The tables of the menus are changed for MySQL / MariaDB.');

        $tooLong = $this->connection->fetchFirstColumn('SELECT id FROM menu_manager_menu_item WHERE CHAR_LENGTH(name) > 255 ORDER BY id');
        $this->abortIf($tooLong !== [], sprintf('The names cannot go back to 255 characters until this is fixed (nothing was changed): the items %s have a longer name, all the languages together.', implode(', ', array_map(strval(...), $tooLong))));

        if ($this->typeOfName() === 'text') {
            $this->addSql('ALTER TABLE menu_manager_menu_item MODIFY name VARCHAR(255) DEFAULT NULL');
        }
    }

    private function typeOfName(): ?string
    {
        $type = $this->connection->fetchOne('SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [self::ITEM, 'name']);

        return \is_string($type) ? strtolower($type) : null;
    }
}
