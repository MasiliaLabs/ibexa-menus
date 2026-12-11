<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Support;

use Masilia\IbexaMenus\History\RevisionAuthors;

/** The user who is saving, and the names of the users, said by the test. */
final class FixedRevisionAuthors implements RevisionAuthors
{
    /** @param array<int, string> $names */
    public function __construct(public ?int $current = 14, public array $names = [14 => 'Editor Edith', 15 => 'Editor Eve'])
    {
    }

    public function currentId(): ?int
    {
        return $this->current;
    }

    public function names(array $ids): array
    {
        return array_intersect_key($this->names, array_flip($ids));
    }
}
