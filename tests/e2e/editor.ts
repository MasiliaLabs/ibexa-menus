import { expect } from '@playwright/test';
import type { Locator, Page } from '@playwright/test';

import { MENU_ID } from './dev';

/** Opens the editor of the menu and waits for its tree. */
export async function openEditor(page: Page, id: number = MENU_ID): Promise<void> {
    await page.goto(`/menus/${id}`);
    await expect(page.getByRole('heading', { name: /^Items/ })).toBeVisible();
}

/** The tree of the menu (the second tree of the page: the first is the content of the site). */
export function menuTree(page: Page): Locator {
    return page.getByRole('tree', { name: 'Items of the menu' });
}

/** The tree of the pages of the site. */
export function contentTree(page: Page): Locator {
    return page.getByRole('tree', { name: 'Pages of the site' });
}

/** The names of the items of the menu tree, in order. */
export async function itemNames(page: Page): Promise<string[]> {
    // The tree draws after the page loads: a menu with no item is not read with this helper.
    await expect(menuTree(page).getByRole('treeitem').first()).toBeVisible();
    const names = await menuTree(page).getByRole('treeitem').locator('.masilia-menus-item__name').allTextContents();

    return names.map((name) => name.trim());
}

/** A drag in many small moves: the tree reads the position over its rows on each move to say where the drop goes. */
export async function drag(source: Locator, target: Locator): Promise<void> {
    await source.dragTo(target, { steps: 25 });
}

/** Saves and waits for the flash that says so. */
export async function save(page: Page): Promise<void> {
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('The menu was saved.')).toBeVisible();
}

/** Opens the History section of the editor. */
export async function openHistory(page: Page): Promise<void> {
    await page.locator('.masilia-kit-section', { hasText: 'History' }).getByRole('button', { name: 'Show' }).click();
}
