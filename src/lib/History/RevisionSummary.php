<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\History;

use Masilia\Contracts\IbexaMenus\Value\Item;

/**
 * What a save changed, in numbers: items added, removed, moved (to another parent, or out of their order among their siblings) and changed
 * (what they say: name, address, target, active, content), and whether the settings of the menu (name, type, site) changed.
 *
 * @internal
 */
final class RevisionSummary
{
    /**
     * @param list<Item> $before
     * @param list<Item> $after
     *
     * @return array{added: int, removed: int, moved: int, changed: int, header: bool}
     */
    public static function between(array $before, array $after, bool $headerChanged): array
    {
        $was = RevisionTree::index($before);
        $is = RevisionTree::index($after);

        $added = \count(array_diff_key($is, $was));
        $removed = \count(array_diff_key($was, $is));

        $changed = 0;
        $kept = array_intersect_key($is, $was);
        foreach ($kept as $id => $now) {
            if ($was[$id]['content'] !== $now['content']) {
                ++$changed;
            }
        }

        return ['added' => $added, 'removed' => $removed, 'moved' => self::moved($was, $kept), 'changed' => $changed, 'header' => $headerChanged];
    }

    /**
     * Whether the summary says that nothing was changed.
     *
     * @param array{added: int, removed: int, moved: int, changed: int, header: bool} $summary
     */
    public static function isEmpty(array $summary): bool
    {
        return $summary['added'] === 0 && $summary['removed'] === 0 && $summary['moved'] === 0 && $summary['changed'] === 0 && $summary['header'] === false;
    }

    /**
     * @param array<int, array{parent: ?int, position: int, content: string}> $was
     * @param array<int, array{parent: ?int, position: int, content: string}> $kept the items of the tree after that were there before
     */
    private static function moved(array $was, array $kept): int
    {
        $moved = 0;
        /** @var array<string, array<int, int>> $groups the items that stayed under one parent: their place before, by their place after */
        $groups = [];
        foreach ($kept as $id => $now) {
            if ($was[$id]['parent'] !== $now['parent']) {
                ++$moved;
                continue;
            }
            $groups[(string) ($now['parent'] ?? 'root')][$now['position']] = $was[$id]['position'];
        }

        // Among the items that stayed under a parent, the ones that are out of order are the ones that moved: a longest run that kept its
        // order is what did not move.
        foreach ($groups as $positions) {
            ksort($positions);
            $moved += \count($positions) - self::longestIncreasing(array_values($positions));
        }

        return $moved;
    }

    /** @param list<int> $sequence */
    private static function longestIncreasing(array $sequence): int
    {
        $tails = [];
        foreach ($sequence as $value) {
            $low = 0;
            $high = \count($tails);
            while ($low < $high) {
                $middle = intdiv($low + $high, 2);
                if ($tails[$middle] < $value) {
                    $low = $middle + 1;
                } else {
                    $high = $middle;
                }
            }
            $tails[$low] = $value;
        }

        return \count($tails);
    }
}
