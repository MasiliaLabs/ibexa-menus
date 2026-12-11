<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\History;

/**
 * The people behind the revisions: who is saving now, and how a person is called when the history is shown.
 *
 * @internal
 */
interface RevisionAuthors
{
    /** The user who is saving (null when there is none to say). */
    public function currentId(): ?int;

    /**
     * @param list<int> $ids
     *
     * @return array<int, string> the name of each user that is known; a user that was deleted, or cannot be read, has none
     */
    public function names(array $ids): array;
}
