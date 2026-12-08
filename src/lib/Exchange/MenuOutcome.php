<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Exchange;

/**
 * @internal
 */
final readonly class MenuOutcome
{
    /** @param list<string> $problems each with its path in the file ("menus.2.items.0.url: …") */
    public function __construct(
        public string $name,
        public ImportAction $action,
        public ?int $menuId = null,
        public array $problems = [],
    ) {
    }
}
