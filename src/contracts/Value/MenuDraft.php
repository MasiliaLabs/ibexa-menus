<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMenus\Value;

/** What it takes to create or rename a menu. */
final readonly class MenuDraft
{
    /** @param ?string $remoteId a stable identity to import under; null: one is made up */
    public function __construct(
        public string $name,
        public ?string $type = null,
        public ?int $rootLocationId = null,
        public ?string $remoteId = null,
    ) {
    }
}
