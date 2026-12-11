import { expect, test } from '@playwright/test';

import { MENU_ID } from '../dev';
import { menuTree, openEditor } from '../editor';

test.describe('an item added where there is none', () => {
    test('a link added with the button has its place and asks for a name before the save', async ({ page }) => {
        await openEditor(page, MENU_ID);

        await page.getByRole('button', { name: 'Add a link' }).click();
        await expect(menuTree(page).getByText('Untitled')).toBeVisible();

        await page.getByRole('button', { name: 'Save', exact: true }).click();
        await expect(page.getByText(/cannot be saved yet/)).toBeVisible();
        await expect(page.getByText('The menu was saved.')).toHaveCount(0);
    });
});
