import { expect, test } from '@playwright/test';

import { itemNames, menuTree, openEditor, save } from '../editor';

test.describe('the order of the items', () => {
    test('an item moved down by the menu of its row keeps its place after a save and a reload', async ({ page }) => {
        await openEditor(page);
        const before = await itemNames(page);
        const first = before[0];

        await menuTree(page).getByRole('button', { name: new RegExp(`Actions for .${first}.`) }).first().click();
        await page.getByRole('button', { name: 'Move down' }).click();
        const moved = await itemNames(page);
        expect(moved[0]).not.toBe(first);

        await save(page);
        await page.reload();

        expect(await itemNames(page)).toEqual(moved);
    });

    test('keyboard drag and drop moves an item: pick it up, move it, drop it', async ({ page }) => {
        await openEditor(page);
        const before = await itemNames(page);

        // The defaults of the tree component: Ctrl+Shift+D picks the focused item up, the arrows choose the place, Enter drops it.
        await menuTree(page).getByRole('treeitem').first().focus();
        await page.keyboard.press('Control+Shift+D');
        await page.keyboard.press('ArrowDown');
        await page.keyboard.press('ArrowDown');
        await page.keyboard.press('Enter');

        expect(await itemNames(page)).not.toEqual(before);
    });
});
