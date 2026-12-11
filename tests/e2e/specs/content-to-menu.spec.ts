import { expect, test } from '@playwright/test';

import { contentTree, drag, itemNames, menuTree, openEditor, save } from '../editor';

test.describe('pages dragged into the menu', () => {
    test('a page found by the search is dragged into a group, saved, and still there after a reload', async ({ page }) => {
        await openEditor(page);
        const before = await itemNames(page);
        expect(before).not.toContain('Simple form test page');

        await page.getByPlaceholder('Search a page…').fill('simple');
        const result = page.locator('.masilia-menus-search__row', { hasText: 'Simple form test page' });
        await expect(result).toBeVisible();
        await drag(result, menuTree(page).getByRole('treeitem').filter({ hasText: 'Our work' }).first());

        await expect(menuTree(page).getByText('Simple form test page')).toBeVisible();
        await save(page);

        await page.reload();
        await expect(menuTree(page).getByText('Simple form test page')).toBeVisible();
    });

    test('a page of the content tree is dragged into the menu, and the tree says that the menu has it', async ({ page }) => {
        await openEditor(page);
        const row = contentTree(page).getByRole('treeitem').filter({ hasText: 'Form builder test page' }).first();
        await expect(row).toBeVisible();

        await drag(row, menuTree(page).getByRole('treeitem').filter({ hasText: 'Our work' }).first());

        await expect(menuTree(page).getByText('Form builder test page')).toBeVisible();
        await expect(row.getByText('In this menu')).toBeVisible();
    });
});
