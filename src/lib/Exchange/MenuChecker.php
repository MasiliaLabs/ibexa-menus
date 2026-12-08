<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Exchange;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Reads the rows of the item table as they are stored, which the entities hide: they fall back on the address when `content_id` is empty,
 * and read an old plain-text name as a text for every language. Rows written by raw SQL (a migration of the host, a rollback to the fork)
 * can be in either state.
 *
 *  - `content_id` empty, or not the content that the address `content:<id>` names: the address is right (it is what the fork writes), `fix` copies it;
 *  - a content that no longer exists: reported, nothing to repair here;
 *  - a name that is plain text and not a JSON object by language: reported for information, the next save of the menu writes it as JSON.
 *
 * @internal
 */
final readonly class MenuChecker
{
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @return array{findings: list<CheckFinding>, fixed: int} the findings are those found, `fixed` how many `fix` repaired
     */
    public function check(bool $fix = false): array
    {
        /** @var list<array{id: int|string, menu_id: int|string, type: string, url: ?string, content_id: int|string|null, name: ?string}> $rows */
        $rows = $this->connection->fetchAllAssociative('SELECT id, menu_id, type, url, content_id, name FROM menu_manager_menu_item ORDER BY menu_id, id');

        $findings = [];
        $repairs = [];
        $wanted = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $menuId = (int) $row['menu_id'];
            $name = $row['name'];
            if ($name !== null && $name !== '' && !str_starts_with(ltrim($name), '{')) {
                $findings[] = new CheckFinding(CheckFinding::LEGACY_NAME, $menuId, $id, sprintf('Item %d: the name is plain text, not a text for each language.', $id), false, false);
            }
            if ($row['type'] !== 'contentmenuitem') {
                continue;
            }

            $fromUrl = preg_match('/^content:(\d+)$/', (string) $row['url'], $match) === 1 ? (int) $match[1] : null;
            $stored = $row['content_id'] === null ? null : (int) $row['content_id'];
            $contentId = $fromUrl ?? $stored;
            if ($contentId === null) {
                $findings[] = new CheckFinding(CheckFinding::NO_CONTENT, $menuId, $id, sprintf('Item %d is a content item, but neither its address nor content_id names a content.', $id), false, true);
                continue;
            }
            $wanted[$id] = $contentId;

            if ($stored === null) {
                $findings[] = new CheckFinding(CheckFinding::CONTENT_ID_MISSING, $menuId, $id, sprintf('Item %d: content_id is empty (its address says content %d).', $id, $contentId), $fromUrl !== null, true);
            } elseif ($fromUrl !== null && $stored !== $fromUrl) {
                $findings[] = new CheckFinding(CheckFinding::CONTENT_ID_MISMATCH, $menuId, $id, sprintf('Item %d: content_id is %d, its address says content %d.', $id, $stored, $fromUrl), true, true);
            } else {
                continue;
            }
            if ($fromUrl !== null) {
                $repairs[$id] = $fromUrl;
            }
        }

        if ($wanted !== []) {
            $existing = array_flip(array_map(intval(...), $this->connection->fetchFirstColumn(
                'SELECT id FROM ibexa_content WHERE id IN (?)',
                [array_values(array_unique($wanted))],
                [ArrayParameterType::INTEGER],
            )));
            foreach ($rows as $stored) {
                $id = (int) $stored['id'];
                if (isset($wanted[$id]) && !isset($existing[$wanted[$id]])) {
                    $findings[] = new CheckFinding(CheckFinding::CONTENT_GONE, (int) $stored['menu_id'], $id, sprintf('Item %d points at the content %d, which does not exist.', $id, $wanted[$id]), false, true);
                }
            }
        }

        $fixed = 0;
        if ($fix) {
            foreach ($repairs as $id => $contentId) {
                $fixed += (int) $this->connection->executeStatement('UPDATE menu_manager_menu_item SET content_id = ? WHERE id = ?', [$contentId, $id]);
            }
        }

        return ['findings' => $findings, 'fixed' => $fixed];
    }
}
