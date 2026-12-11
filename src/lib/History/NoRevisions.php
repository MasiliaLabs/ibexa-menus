<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\History;

use Masilia\IbexaMenus\Persistence\Entity\Menu;

/**
 * No history: what a service that is not given a recorder does (and what a size of 0 comes to).
 *
 * @internal
 */
final readonly class NoRevisions implements RevisionRecorder
{
    public function record(Menu $menu, array $before, array $after, array $headerBefore, array $headerAfter, string $versionBefore, string $versionAfter): void
    {
    }

    public function forget(Menu $menu): void
    {
    }
}
