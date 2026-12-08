<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Api;

/**
 * A location as the editor of a menu shows it: its name and the names above it (without the root of the tree).
 *
 * @internal
 */
final readonly class LocationSummary
{
    /** @param list<string> $path */
    public function __construct(
        public int $id,
        public string $name,
        public array $path,
    ) {
    }
}
