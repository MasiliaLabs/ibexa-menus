import { writeFileSync } from 'node:fs';
import path from 'node:path';

import { AFTER, BASELINE, console, projectDir, readVar, removeVar, sql } from './dev';

/**
 * The menus as they were: what the run added (menus and items called `E2E …` or with a remote id that starts with `e2e-`) is deleted, the
 * menus are imported again, the history of the run is deleted, and the two exports are compared.
 */
export default function globalTeardown(): void {
    deletePages();
    sql('DELETE FROM menu_manager_menu_revision');
    sql("UPDATE menu_manager_menu_item SET parent_id = NULL WHERE menu_id IN (SELECT id FROM menu_manager_menu WHERE remote_id LIKE 'e2e-%')");
    sql("DELETE FROM menu_manager_menu_item WHERE menu_id IN (SELECT id FROM menu_manager_menu WHERE remote_id LIKE 'e2e-%')");
    sql("DELETE FROM menu_manager_menu WHERE remote_id LIKE 'e2e-%'");

    console('masilia:menus:import', BASELINE);
    // The items that the specs added to the menu of the dev data are removed by the import (it saves the tree of the file).
    sql('DELETE FROM menu_manager_menu_revision');
    console('cache:pool:clear', 'cache.redis');
    console('masilia:menus:export', '-o', AFTER, '--silent');

    const same = readVar(BASELINE) === readVar(AFTER);
    removeVar(AFTER);
    if (!same) {
        throw new Error(`The menus are not as they were before the run: compare ${BASELINE} with a new export (masilia:menus:export). The file is kept.`);
    }
    removeVar(BASELINE);
    removeVar('var/e2e-site-ar.json');
}

/** The pages that the specs created (`E2E placement …`) are deleted by a migration, as the admin does (the delete event takes their items). */
function deletePages(): void {
    const ids = sql("SELECT id FROM ibexa_content WHERE name LIKE 'E2E placement %'").split('\n').map((line) => line.trim()).filter((line) => /^\d+$/.test(line));
    if (ids.length === 0) {
        return;
    }
    const file = `var/e2e-clean-${Date.now()}.yml`;
    writeFileSync(path.join(projectDir(), file), `-\n    type: content\n    mode: delete\n    match:\n        content_id: [${ids.join(', ')}]\n`);
    console('kaliop:migration:migrate', '--no-interaction', `--path=${file}`);
    removeVar(file);
    sql(`DELETE FROM kaliop_migrations WHERE migration LIKE 'e2e-clean-%'`);
}
