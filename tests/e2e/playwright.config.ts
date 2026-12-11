import { defineConfig } from '@playwright/test';

/**
 * The browser tests of the menu editor, **on demand** against a dev instance (they change its menus and put them back).
 *
 *   cd tests/e2e && npm install && npx playwright install chromium     (the first time: downloads Playwright and Chromium)
 *   npx playwright codegen --save-storage=.auth/admin.json https://admin.imal.ddev.site     (log in yourself, close the window)
 *   E2E_BASE_URL=https://admin.imal.ddev.site E2E_STORAGE_STATE=.auth/admin.json E2E_PROJECT_DIR=/path/to/imal-back/ibexa npx playwright test
 *
 * - E2E_BASE_URL       the admin of the instance (no trailing slash)
 * - E2E_STORAGE_STATE  the session of an administrator, saved by codegen: **nothing here types a password**
 * - E2E_PROJECT_DIR    the folder of the Symfony application (where `ddev exec php bin/console` runs)
 * - E2E_FRONT_URL      optional: a front site of that instance, for the spec of the siteaccess menu
 * - E2E_MENU_ID        the menu the specs change (default 1); it needs a Link and a few pages, as the dev data has
 *
 * Before the run the menus are exported; after it they are imported again and the history written by the run is deleted, so that the data
 * is as it was (the teardown compares the two exports and fails if they differ).
 */
export default defineConfig({
    testDir: './specs',
    globalSetup: './global-setup.ts',
    globalTeardown: './global-teardown.ts',
    // The specs change one menu one after the other.
    workers: 1,
    fullyParallel: false,
    retries: 0,
    timeout: 60_000,
    reporter: [['list']],
    use: {
        baseURL: process.env.E2E_BASE_URL,
        storageState: process.env.E2E_STORAGE_STATE,
        ignoreHTTPSErrors: true,
        trace: 'retain-on-failure',
        locale: 'en-GB',
        // Tall enough for the two trees to be on screen together: a drag starts where the mouse is, so a source that is scrolled away is not the one dragged.
        viewport: { width: 1600, height: 1500 },
    },
});
