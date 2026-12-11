import { expect, test } from '@playwright/test';

import { itemNames, openEditor, openHistory, save } from '../editor';

test.describe('the history of a menu', () => {
    test('a change is listed, and restoring the state before it takes the menu back', async ({ page }) => {
        await openEditor(page);
        const before = await itemNames(page);

        await page.getByRole('button', { name: 'Add a link' }).click();
        await page.getByLabel('Name').first().fill('E2E history link');
        await page.getByLabel('Address').first().fill('/e2e-history');
        await save(page);
        expect(await itemNames(page)).toContain('E2E history link');

        await openHistory(page);
        await expect(page.getByRole('row').filter({ hasText: '1 added' }).first()).toBeVisible();

        // The restore is disabled while there are unsaved changes: nothing is unsaved here. The row before the last is the one to go back to.
        const previous = page.getByRole('row').filter({ has: page.getByRole('button', { name: 'Restore' }) }).first();
        await previous.getByRole('button', { name: 'Restore' }).click();
        await page.getByRole('alertdialog').getByRole('button', { name: 'Restore' }).click();

        await expect(page.getByText('The menu was restored.')).toBeVisible();
        expect(await itemNames(page)).toEqual(before);
        await expect(page.getByRole('row').filter({ hasText: '1 removed' }).first()).toBeVisible();
    });
});
