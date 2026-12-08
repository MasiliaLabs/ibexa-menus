<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\HttpCache;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Asks the tables of the menus.
 *
 * @internal
 */
final readonly class DbalAffectedMenus implements AffectedMenus
{
    public function __construct(private Connection $connection)
    {
    }

    public function byContent(array $contentIds): array
    {
        if ($contentIds === []) {
            return [];
        }

        return $this->ids('SELECT DISTINCT menu_id FROM menu_manager_menu_item WHERE content_id IN (?) ORDER BY menu_id', $contentIds);
    }

    public function bySiteRoot(array $locationIds): array
    {
        if ($locationIds === []) {
            return [];
        }

        return $this->ids('SELECT id FROM menu_manager_menu WHERE root_location_id IN (?) ORDER BY id', $locationIds);
    }

    /**
     * @param list<int> $values
     *
     * @return list<int>
     */
    private function ids(string $sql, array $values): array
    {
        return array_map(intval(...), $this->connection->fetchFirstColumn($sql, [$values], [ArrayParameterType::INTEGER]));
    }
}
