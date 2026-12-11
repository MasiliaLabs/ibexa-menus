import { expect, test } from '@playwright/test';

import { itemNames, menuTree, openEditor, save } from '../editor';

test.describe('two editors', () => {
    test('a save over a menu that someone else changed is refused and nothing is lost on the other side', async ({ browser }) => {
        const first = await browser.newContext({ storageState: process.env.E2E_STORAGE_STATE, baseURL: process.env.E2E_BASE_URL, ignoreHTTPSErrors: true });
        const second = await browser.newContext({ storageState: process.env.E2E_STORAGE_STATE, baseURL: process.env.E2E_BASE_URL, ignoreHTTPSErrors: true });
        const a = await first.newPage();
        const b = await second.newPage();
        await openEditor(a);
        await openEditor(b);

        // A changes the menu and saves.
        await a.getByRole('button', { name: 'Add a link' }).click();
        await a.getByLabel('Name').first().fill('E2E conflict link');
        await a.getByLabel('Address').first().fill('/e2e-conflict');
        await save(a);

        // B read the menu before that: its change is refused.
        await b.getByRole('button', { name: 'Add a link' }).click();
        await b.getByLabel('Name').first().fill('E2E other link');
        await b.getByLabel('Address').first().fill('/e2e-other');
        await b.getByRole('button', { name: 'Save', exact: true }).click();
        await expect(b.getByText('The menu was changed by someone else.')).toBeVisible();

        await b.getByRole('button', { name: 'Reload the menu' }).click();
        await expect(menuTree(b).getByText('E2E conflict link')).toBeVisible();
        const names = await itemNames(b);
        expect(names).toContain('E2E conflict link');
        expect(names).not.toContain('E2E other link');
        await expect(menuTree(b)).toBeVisible();

        await first.close();
        await second.close();
    });
});
