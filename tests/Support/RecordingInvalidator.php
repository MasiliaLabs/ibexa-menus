<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Support;

use Masilia\IbexaMenus\Cache\MenuCacheInvalidator;

/** Writes what it is told in the log of the repository, so that a test can say what came before what. */
final readonly class RecordingInvalidator implements MenuCacheInvalidator
{
    public function __construct(private InMemoryMenuRepository $repository)
    {
    }

    public function menuChanged(int $menuId): void
    {
        $this->repository->log[] = 'menu:'.$menuId;
    }

    public function menusChanged(): void
    {
        $this->repository->log[] = 'menus';
    }
}
