import { execFileSync } from 'node:child_process';
import { readFileSync, rmSync } from 'node:fs';
import path from 'node:path';

/** The folder of the Symfony application, where the console runs through DDEV. */
export function projectDir(): string {
    const dir = process.env.E2E_PROJECT_DIR;
    if (dir === undefined || dir === '') {
        throw new Error('E2E_PROJECT_DIR is not set: it is the folder of the Symfony application (where `ddev exec php bin/console` runs).');
    }

    return dir;
}

/** Runs a console command of the application through DDEV and gives what it printed. */
export function console(...args: string[]): string {
    return execFileSync('ddev', ['exec', 'php', 'bin/console', ...args], { cwd: projectDir(), encoding: 'utf8' });
}

/** Runs a SQL statement on the database of the instance. */
export function sql(statement: string): string {
    return execFileSync('ddev', ['mysql', '-N', '-e', statement], { cwd: projectDir(), encoding: 'utf8' });
}

/** Where the export of before the run is kept: in the `var` folder of the application, which DDEV shares. */
export const BASELINE = 'var/e2e-menus-before.json';
export const AFTER = 'var/e2e-menus-after.json';

export function readVar(file: string): string {
    return readFileSync(path.join(projectDir(), file), 'utf8');
}

export function removeVar(file: string): void {
    rmSync(path.join(projectDir(), file), { force: true });
}

/** The id of the menu the specs change. */
export const MENU_ID = Number(process.env.E2E_MENU_ID ?? 1);
