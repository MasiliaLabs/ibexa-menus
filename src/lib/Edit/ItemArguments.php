<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Edit;

use Masilia\Contracts\IbexaMenus\Exception\InvalidMenu;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\IbexaMenus\Api\TreeMapper;

/**
 * The items an assistant (or a script) describes: `{kind, name, url, target, active, content_id, children}`, a text being a string for
 * every language or an object with a text by language. They are read by the mapper of the API, so that a mistake has the same path.
 * Each new item gets a key (`new.0`, `new.0.1`…), with which the service answers with the id it gave.
 *
 * @internal
 */
final readonly class ItemArguments
{
    public function __construct(private TreeMapper $mapper)
    {
    }

    /**
     * @return list<ItemDraft>
     *
     * @throws InvalidMenu
     */
    public function drafts(mixed $items): array
    {
        return $this->mapper->drafts($this->level($items, 'new'));
    }

    /** @return mixed what the mapper reads (what is not a list or an object is passed on, for the mapper to refuse) */
    private function level(mixed $items, string $path): mixed
    {
        if (!\is_array($items) || !array_is_list($items)) {
            return $items;
        }

        $level = [];
        foreach ($items as $index => $item) {
            if (!\is_array($item)) {
                $level[] = $item;
                continue;
            }
            $here = $path.'.'.$index;
            $level[] = array_filter([
                'kind' => $item['kind'] ?? null,
                'name' => $this->text($item['name'] ?? null),
                'url' => $this->text($item['url'] ?? null),
                'target' => $item['target'] ?? null,
                'active' => $item['active'] ?? null,
                'contentId' => $item['content_id'] ?? null,
                'key' => $here,
                'children' => $this->level($item['children'] ?? [], $here),
            ], static fn (mixed $value): bool => $value !== null);
        }

        return $level;
    }

    /** A string is the text for every language. */
    private function text(mixed $text): mixed
    {
        return \is_string($text) ? [LocalizedText::ANY => $text] : $text;
    }
}
