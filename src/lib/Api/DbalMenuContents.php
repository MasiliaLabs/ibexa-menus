<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Api;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/** @internal */
final readonly class DbalMenuContents implements MenuContents
{
    public function __construct(private Connection $connection)
    {
    }

    public function inMenu(int $menuId, array $contentIds): array
    {
        if ($contentIds === []) {
            return [];
        }

        return array_map(intval(...), $this->connection->fetchFirstColumn(
            'SELECT DISTINCT content_id FROM menu_manager_menu_item WHERE menu_id = ? AND content_id IN (?) ORDER BY content_id',
            [$menuId, array_values(array_unique($contentIds))],
            [ParameterType::INTEGER, ArrayParameterType::INTEGER],
        ));
    }
}
