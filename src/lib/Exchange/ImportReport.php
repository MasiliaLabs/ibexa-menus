<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Exchange;

/**
 * @internal
 */
final readonly class ImportReport
{
    /** @param list<MenuOutcome> $outcomes */
    public function __construct(public array $outcomes, public bool $dryRun)
    {
    }

    public function count(ImportAction ...$actions): int
    {
        return \count(array_filter($this->outcomes, static fn (MenuOutcome $outcome): bool => \in_array($outcome->action, $actions, true)));
    }

    /** How many menus the import changed (in a dry run: would change). */
    public function changes(): int
    {
        return $this->count(ImportAction::Created, ImportAction::Updated);
    }

    public function failed(): bool
    {
        return $this->count(ImportAction::Failed) > 0;
    }
}
