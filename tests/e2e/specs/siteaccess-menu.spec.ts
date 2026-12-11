import { writeFileSync } from 'node:fs';
import path from 'node:path';

import { expect, test } from '@playwright/test';

import { console, projectDir, sql } from '../dev';

/**
 * A menu made for one siteaccess takes the place of the menu of its site on that siteaccess only (the Arabic siteaccess of imal here), and the
 * menu of the site stays on the others. It needs E2E_FRONT_URL: the front of the site of the menu, English at its root and Arabic under /ar.
 * The menu of the test is imported from a file and deleted by the teardown (everything named `E2E …`).
 */
test.describe('a menu for one siteaccess', () => {
    test.skip(process.env.E2E_FRONT_URL === undefined, 'E2E_FRONT_URL is not set');

    test('the menu of the siteaccess is shown there, and the menu of the site everywhere else', async ({ page }) => {
        const front = (process.env.E2E_FRONT_URL as string).replace(/\/$/, '');
        const everyLanguage = (text: string): Record<string, string> => ({ 'eng-GB': text, 'fre-FR': text, 'ara-MA': text });
        const document = {
            format: 'masilia-menus/1',
            menus: [{ name: 'E2E main for the Arabic siteaccess', type: 'main', remote_id: 'e2e-main-site-ar', scope: 'site_ar', items: [{ remote_id: 'e2e-main-site-ar-link', kind: 'link', name: everyLanguage('E2E only in Arabic'), url: { 'eng-GB': '/e2e' } }] }],
        };
        writeFileSync(path.join(projectDir(), 'var/e2e-site-ar.json'), JSON.stringify(document));
        console('masilia:menus:import', 'var/e2e-site-ar.json');
        console('cache:pool:clear', 'cache.redis');

        await page.goto(`${front}/ar`);
        await expect(page.getByText('E2E only in Arabic').first()).toBeVisible();

        for (const url of [front, `${front}/fr`]) {
            await page.goto(url);
            await expect(page.getByText('E2E only in Arabic')).toHaveCount(0);
        }

        expect(Number(sql("SELECT COUNT(*) FROM menu_manager_menu WHERE remote_id = 'e2e-main-site-ar'").trim())).toBe(1);
    });
});
