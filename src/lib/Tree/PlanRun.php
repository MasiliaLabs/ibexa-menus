<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tree;

use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\Problem;

/**
 * What a planning remembers while it walks the draft.
 *
 * @internal
 */
final class PlanRun
{
    /** @var list<Problem> */
    public array $problems = [];

    /** @var array<int, true> the items of the menu that the draft keeps */
    public array $keptIds = [];

    /** @var array<string, true> */
    public array $keys = [];

    /** @var array<string, true> */
    public array $remoteIds;

    /**
     * @param array<int, Item> $existing the items that are in the menu, by id, at any depth
     */
    public function __construct(public readonly array $existing)
    {
        $this->remoteIds = [];
        foreach ($existing as $item) {
            $this->remoteIds[$item->remoteId] = true;
        }
    }

    public function problem(string $path, string $message): void
    {
        $this->problems[] = new Problem($path, $message);
    }
}
