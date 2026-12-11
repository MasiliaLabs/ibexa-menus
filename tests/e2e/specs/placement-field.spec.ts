import { expect, test } from '@playwright/test';

import { sql } from '../dev';

/**
 * The field `menuitem` of a content form: a page created under the home page, in a menu of the site, is an item of that menu once it is
 * published (the item is read from the table; the teardown deletes the page).
 */
test.describe('the field of the content form', () => {
    test('a page is created, put in a menu by the field, published, and its item is in the table', async ({ page }) => {
        const name = `E2E placement ${Date.now()}`;
        await page.goto('/content/create/proxy/page/eng-GB/62');
        await page.getByLabel('Title').first().fill(name);

        // The menus are the ones of the site of the page; ticking one loads its tree.
        const menu = page.getByRole('checkbox', { name: /Imal Main menu/ });
        await menu.click();
        await expect(menu).toBeChecked();
        await expect(page.getByText('This page').first()).toBeVisible();

        await page.getByRole('button', { name: /^Publish/ }).first().click();
        await expect(page.getByText(name).first()).toBeVisible();

        // The item (the page is found by its name: Solr is not asked, the database is).
        const items = sql(`SELECT COUNT(*) FROM menu_manager_menu_item i JOIN ibexa_content c ON c.id = i.content_id WHERE c.name = '${name}'`);
        expect(Number(items.trim())).toBe(1);

        // The page is deleted by the teardown (a migration that deletes the contents called `E2E placement …`): the item goes with it.
    });
});
