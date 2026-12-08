<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Placement;

use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\IbexaMenus\Api\ContentSummaries;

/**
 * What an editor reads for an item of a menu: its own text, else (a page that was put in the menu has none) the name of its content.
 *
 * @internal
 */
final readonly class ItemLabels
{
    public function __construct(private ContentSummaries $contents)
    {
    }

    /**
     * @param list<Item>   $items     the items of one or more menus, with what is under them
     * @param list<string> $languages by priority
     *
     * @return array<int, string> the label of each item, by the id of the item
     */
    public function of(array $items, array $languages): array
    {
        $flat = [];
        $this->flatten($items, $flat);

        $contentIds = [];
        foreach ($flat as $item) {
            if ($item->contentId !== null && $item->name->isEmpty()) {
                $contentIds[] = $item->contentId;
            }
        }
        $summaries = $contentIds === [] ? [] : $this->contents->find(array_values(array_unique($contentIds)));

        $labels = [];
        foreach ($flat as $item) {
            $own = array_values($item->name->toArray());
            $text = $item->name->resolve($languages) ?? ($own[0] ?? null);
            if (($text === null || $text === '') && $item->contentId !== null) {
                $text = ($summaries[$item->contentId] ?? null)?->name;
            }
            $labels[$item->id] = $text === null || $text === '' ? '#'.$item->id : $text;
        }

        return $labels;
    }

    /**
     * @param list<Item> $items
     * @param list<Item> $into
     */
    private function flatten(array $items, array &$into): void
    {
        foreach ($items as $item) {
            $into[] = $item;
            $this->flatten($item->children, $into);
        }
    }
}
