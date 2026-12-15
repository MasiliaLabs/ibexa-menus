<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Exchange;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\IbexaMenus\Scope\MenuReach;
use Masilia\IbexaMenus\Scope\Scopes;
use Masilia\IbexaMenus\Tree\UrlPolicy;

/**
 * Reads the rows of the item table as they are stored, which the entities hide: they fall back on the address when `content_id` is empty,
 * and read an old plain-text name as a text for every language. Rows written by raw SQL (a migration of the host, a rollback to the fork)
 * can be in either state.
 *
 *  - `content_id` empty, or not the content that the address `content:<id>` names: the address is right (it is what the fork writes), `fix` copies it;
 *  - a content that no longer exists: reported, nothing to repair here;
 *  - a menu that only knows the root of its site (before the scopes): `fix` gives it the one site that has this root, unless that site has
 *    a menu of this type already, or no site has the root, or several do (reported, the menu goes on working through its root);
 *  - a menu whose scope is no site or siteaccess of this installation: reported (the menu is not shown any more);
 *  - a menu whose stored root is not the one of its scope (a siteaccess was moved to another root): `fix` writes the root of the scope;
 *  - a link whose address the policy of the editor refuses today (for instance `//host/path`, which a browser takes for another host): reported,
 *    the editor cannot save the menu until it is changed;
 *  - a name that is plain text and not a JSON object by language: reported for information, the next save of the menu writes it as JSON;
 *  - a link or a group with no name in the languages of a siteaccess that shows the menu: reported for information, it is not shown there (add the
 *    text in the language of that siteaccess; a page is not concerned, it takes the name of the page).
 *
 * @internal
 */
final readonly class MenuChecker
{
    public function __construct(private Connection $connection, private Scopes $scopes, private UrlPolicy $urls = new UrlPolicy())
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
            if ($row['type'] === 'menuitem') {
                foreach (LocalizedText::fromStorage($row['url'])->toArray() as $language => $url) {
                    if (!$this->urls->isAllowed($url)) {
                        $findings[] = new CheckFinding(CheckFinding::URL_REFUSED, $menuId, $id, sprintf('Item %d: the address "%s" (%s) is not allowed: use a path, an anchor, or an address that starts with http://, https://, mailto: or tel:.', $id, $url, $language), false, true);
                    }
                }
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

        $scopeRepairs = $this->checkScopes($findings);
        $this->checkTranslations($rows, $findings);

        $fixed = 0;
        if ($fix) {
            foreach ($scopeRepairs as $menuId => $set) {
                $fixed += (int) $this->connection->update('menu_manager_menu', $set, ['id' => $menuId]);
            }
            foreach ($repairs as $id => $contentId) {
                $fixed += (int) $this->connection->executeStatement('UPDATE menu_manager_menu_item SET content_id = ? WHERE id = ?', [$contentId, $id]);
            }
        }

        return ['findings' => $findings, 'fixed' => $fixed];
    }

    /**
     * @param list<array{id: int|string, menu_id: int|string, type: string, url: ?string, content_id: int|string|null, name: ?string}> $rows
     * @param list<CheckFinding>                                                                                                       $findings
     */
    private function checkTranslations(array $rows, array &$findings): void
    {
        /** @var list<array{id: int|string, scope: ?string, root_location_id: int|string|null}> $menus */
        $menus = $this->connection->fetchAllAssociative('SELECT id, scope, root_location_id FROM menu_manager_menu');
        $shown = [];
        foreach ($menus as $menu) {
            $shown[(int) $menu['id']] = [$menu['scope'], $menu['root_location_id'] === null ? null : (int) $menu['root_location_id']];
        }

        $reach = new MenuReach($this->scopes);
        foreach ($rows as $row) {
            $menuId = (int) $row['menu_id'];
            if ($row['type'] === ItemKind::Content->value || !isset($shown[$menuId])) {
                continue;
            }
            $without = $reach->withoutText(LocalizedText::fromStorage($row['name']), $shown[$menuId][0], $shown[$menuId][1]);
            if ($without === []) {
                continue;
            }
            $id = (int) $row['id'];
            $findings[] = new CheckFinding(CheckFinding::UNTRANSLATED, $menuId, $id, sprintf('Item %d has no name in the language of %s: it is not shown there.', $id, implode(', ', $without)), false, false);
        }
    }

    /**
     * @param list<CheckFinding> $findings
     *
     * @return array<int, array<string, int|string|null>> what `fix` writes to a menu row, by menu id
     */
    private function checkScopes(array &$findings): array
    {
        /** @var list<array{id: int|string, name: string, type: ?string, root_location_id: int|string|null, scope: ?string}> $menus */
        $menus = $this->connection->fetchAllAssociative('SELECT id, name, type, root_location_id, scope FROM menu_manager_menu ORDER BY id');

        $taken = [];
        foreach ($menus as $menu) {
            if ($menu['scope'] !== null && $menu['type'] !== null) {
                $taken[$menu['type']."\0".$menu['scope']] = true;
            }
        }

        $repairs = [];
        foreach ($menus as $menu) {
            $id = (int) $menu['id'];
            $root = $menu['root_location_id'] === null ? null : (int) $menu['root_location_id'];

            if ($menu['scope'] === null) {
                if ($root === null) {
                    continue;
                }
                $sites = $this->scopes->sitesOfRoot($root);
                if (\count($sites) !== 1) {
                    $findings[] = new CheckFinding(CheckFinding::LEGACY_SCOPE, $id, 0, sprintf('Menu %d "%s" belongs to the location %d, and %s: it works through its root; choose its site in the editor.', $id, $menu['name'], $root, $sites === [] ? 'no site has it' : 'several sites have it ('.implode(', ', $sites).')'), false, false);
                    continue;
                }
                $key = $menu['type']."\0".$sites[0];
                if ($menu['type'] !== null && isset($taken[$key])) {
                    $findings[] = new CheckFinding(CheckFinding::LEGACY_SCOPE, $id, 0, sprintf('Menu %d "%s" belongs to the location %d, which is the site "%s", but that site has a menu of the type "%s" already: it works through its root; merge the two menus.', $id, $menu['name'], $root, $sites[0], $menu['type']), false, false);
                    continue;
                }
                $findings[] = new CheckFinding(CheckFinding::LEGACY_SCOPE, $id, 0, sprintf('Menu %d "%s" belongs to the location %d, not to a site: it should be for the site "%s".', $id, $menu['name'], $root, $sites[0]), true, false);
                $repairs[$id] = ['scope' => $sites[0]];
                $taken[$key] = true;
                continue;
            }

            if (!$this->scopes->isKnown($menu['scope'])) {
                $findings[] = new CheckFinding(CheckFinding::UNKNOWN_SCOPE, $id, 0, sprintf('Menu %d "%s" is for "%s", which is no site or siteaccess of this installation: it is not shown.', $id, $menu['name'], $menu['scope']), false, true);
                continue;
            }
            $wanted = $this->scopes->rootOf($menu['scope']);
            if ($wanted !== $root) {
                $findings[] = new CheckFinding(CheckFinding::ROOT_OF_SCOPE, $id, 0, sprintf('Menu %d "%s": its stored root is %s, the root of "%s" is %s.', $id, $menu['name'], $root ?? 'none', $menu['scope'], $wanted ?? 'none'), true, true);
                $repairs[$id] = ['root_location_id' => $wanted];
            }
        }

        return $repairs;
    }
}
