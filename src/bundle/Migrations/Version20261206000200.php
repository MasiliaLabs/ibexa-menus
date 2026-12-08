<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMenus\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The policies of the roles: what the menu manager of Novactive called menu_manager/list, view, new, edit and delete are masilia_menu/view
 * and masilia_menu/manage. A role that had a policy keeps what it allowed: reading (list, view) and changing (new, edit, delete).
 *
 * Safe to run twice: when nothing is called menu_manager, nothing changes.
 *
 * @internal
 */
final class Version20261206000200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rename the policies menu_manager/* of the roles to masilia_menu/view and masilia_menu/manage.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'The policies are changed for MySQL / MariaDB.');

        $this->addSql(<<<'SQL'
            UPDATE ibexa_policy
            SET module_name = 'masilia_menu',
                function_name = CASE function_name
                    WHEN 'list' THEN 'view'
                    WHEN 'view' THEN 'view'
                    WHEN 'new' THEN 'manage'
                    WHEN 'edit' THEN 'manage'
                    WHEN 'delete' THEN 'manage'
                    ELSE function_name
                END
            WHERE module_name = 'menu_manager'
            SQL);

        // Two policies of a role that now say the same (list and view) are one: the first stays, with nothing of the other left behind.
        $same = "JOIN ibexa_policy q ON q.role_id = p.role_id AND q.module_name = p.module_name AND q.function_name = p.function_name AND q.original_id = p.original_id AND q.id < p.id WHERE p.module_name = 'masilia_menu'";
        $this->addSql('DELETE v FROM ibexa_policy_limitation_value v JOIN ibexa_policy_limitation l ON l.id = v.limitation_id JOIN ibexa_policy p ON p.id = l.policy_id '.$same);
        $this->addSql('DELETE l FROM ibexa_policy_limitation l JOIN ibexa_policy p ON p.id = l.policy_id '.$same);
        $this->addSql('DELETE p FROM ibexa_policy p '.$same);
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'The policies are changed for MySQL / MariaDB.');

        // What a role could do with one policy, it could with the ones it had: view was list and view, manage was new, edit and delete.
        // (A draft of a role, which points to the policy it replaces, is not carried back: it is a copy that is made again.)
        $back = ['view' => ['list', 'view'], 'manage' => ['new', 'edit', 'delete'], '*' => ['*']];
        foreach ($back as $function => $functions) {
            foreach ($functions as $old) {
                $this->addSql(sprintf(
                    "INSERT INTO ibexa_policy (function_name, module_name, original_id, role_id) SELECT '%s', 'menu_manager', 0, role_id FROM ibexa_policy WHERE module_name = 'masilia_menu' AND function_name = '%s' AND original_id = 0",
                    $old,
                    $function,
                ));
            }
        }
        $this->addSql("DELETE v FROM ibexa_policy_limitation_value v JOIN ibexa_policy_limitation l ON l.id = v.limitation_id JOIN ibexa_policy p ON p.id = l.policy_id WHERE p.module_name = 'masilia_menu'");
        $this->addSql("DELETE l FROM ibexa_policy_limitation l JOIN ibexa_policy p ON p.id = l.policy_id WHERE p.module_name = 'masilia_menu'");
        $this->addSql("DELETE FROM ibexa_policy WHERE module_name = 'masilia_menu'");
    }
}
