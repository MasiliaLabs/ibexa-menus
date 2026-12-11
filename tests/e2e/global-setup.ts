import { BASELINE, console } from './dev';

/** The menus as they are before the run: what the teardown puts back. */
export default function globalSetup(): void {
    console('masilia:menus:export', '-o', BASELINE, '--silent');
}
