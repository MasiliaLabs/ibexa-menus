<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\History;

use DateTimeImmutable;

/**
 * One line of the history of a menu: when, who, and what changed.
 *
 * @internal
 */
final readonly class RevisionInfo
{
    /**
     * @param ?string                                                                 $userName null when nobody saved it (the baseline), or the user is gone
     * @param array{added: int, removed: int, moved: int, changed: int, header: bool} $summary
     * @param bool                                                                    $baseline the state of the menu before the history began
     * @param bool                                                                    $current  the menu is in this state now
     */
    public function __construct(
        public int $id,
        public DateTimeImmutable $createdAt,
        public ?int $userId,
        public ?string $userName,
        public array $summary,
        public bool $baseline,
        public bool $current,
    ) {
    }
}
