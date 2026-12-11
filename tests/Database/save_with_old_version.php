<?php

declare(strict_types=1);

/*
 * Runs in a process of its own (see MenuLockTest): saves the menu given with the version given, the way a second editor would, and says what
 * happened on the standard output: "conflict", "saved" or the class of what was thrown.
 *
 * Usage: php save_with_old_version.php <menu id> <version>   (the database is MENUS_TEST_DATABASE_URL)
 */

use Masilia\Contracts\IbexaMenus\Exception\VersionConflict;
use Masilia\IbexaMenus\Tests\Database\Database;

require __DIR__.'/../../vendor/autoload.php';

$url = Database::url() ?? throw new RuntimeException('MENUS_TEST_DATABASE_URL is not set.');
$service = Database::service(Database::entities(Database::connection($url)));

try {
    $service->saveTree((int) $argv[1], [], $argv[2]);
    echo 'saved';
} catch (VersionConflict) {
    echo 'conflict';
} catch (Throwable $e) {
    echo $e::class.': '.$e->getMessage();
}
