<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tree;

use Masilia\Contracts\IbexaMenus\Exception\InvalidMenu;
use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;

/**
 * Checks the tree that somebody wants a menu to be, and says what it takes to get there. It touches nothing: it is given what the menu
 * holds and what the draft says, so every way to change a menu (the admin, the API, a migration, the assistant) is held to the same rules.
 *
 * @internal
 */
final readonly class TreePlanner
{
    /** The longest the name of an item can be, in each language (the column is a TEXT that holds all the languages as JSON). */
    public const int MAX_NAME_LENGTH = 255;

    /** The longest an address can be, in each language: what browsers and servers commonly take of a URL. */
    public const int MAX_URL_LENGTH = 2048;

    /** @var list<string> */
    private const array TARGETS = ['_self', '_blank'];

    /** @param list<string> $languages the languages of the site: a text meant for every language is written to each of them */
    public function __construct(
        private array $languages = [],
        private UrlPolicy $urls = new UrlPolicy(),
    ) {
    }

    /**
     * @param list<Item>      $current what the menu holds, first level
     * @param list<ItemDraft> $draft   what it should hold, first level
     *
     * @throws InvalidMenu with every problem found, each with its path ("items.0.children.1.url.fre-FR")
     */
    public function plan(array $current, array $draft): TreePlan
    {
        $run = new PlanRun($this->index($current));

        $items = $this->level($draft, 'items', [], $run);

        if ($run->problems !== []) {
            throw new InvalidMenu($run->problems);
        }

        return new TreePlan($items, array_keys(array_diff_key($run->existing, $run->keptIds)));
    }

    /**
     * @param list<Item> $items
     *
     * @return array<int, Item>
     */
    private function index(array $items): array
    {
        $index = [];
        foreach ($items as $item) {
            $index[$item->id] = $item;
            $index += $this->index($item->children);
        }

        return $index;
    }

    /**
     * @param list<ItemDraft> $drafts
     * @param list<int>       $ancestors the ids of the items this level is inside of
     *
     * @return list<PlannedItem>
     */
    private function level(array $drafts, string $path, array $ancestors, PlanRun $run): array
    {
        $planned = [];
        foreach ($drafts as $position => $draft) {
            $planned[] = $this->item($draft, sprintf('%s.%d', $path, $position), $position, $ancestors, $run);
        }

        return $planned;
    }

    /** @param list<int> $ancestors */
    private function item(ItemDraft $draft, string $path, int $position, array $ancestors, PlanRun $run): PlannedItem
    {
        $existing = $this->checkIdentity($draft, $path, $ancestors, $run);

        $name = $this->storable($draft->name, $path.'.name', $run, self::MAX_NAME_LENGTH);
        if ($draft->kind !== ItemKind::Content && $name->isEmpty()) {
            $run->problem($path.'.name', 'A name is required.');
        }

        $url = LocalizedText::empty();
        if ($draft->kind === ItemKind::Link) {
            $url = $this->storable($draft->url, $path.'.url', $run, self::MAX_URL_LENGTH);
            foreach ($url->toArray() as $language => $text) {
                if (!$this->urls->isAllowed($text)) {
                    $run->problem(sprintf('%s.url.%s', $path, $language), 'The address must be a path or an anchor, or start with http://, https://, mailto: or tel:.');
                }
            }
        }

        $target = $draft->target === '' ? null : $draft->target;
        if ($target !== null && !in_array($target, self::TARGETS, true)) {
            $run->problem($path.'.target', sprintf('The target is one of: %s.', implode(', ', self::TARGETS)));
        }

        $contentId = $this->contentId($draft, $existing, $path, $run);

        $children = $this->level($draft->children, $path.'.children', $draft->id === null ? $ancestors : [...$ancestors, $draft->id], $run);

        return new PlannedItem(
            $draft->id,
            $draft->key,
            $draft->id === null ? $draft->remoteId : null,
            $draft->kind,
            $name,
            $url,
            $target,
            $draft->active,
            $contentId,
            $position,
            $children,
        );
    }

    /**
     * What makes the item the one it says: the id is an item of the menu, once, and not inside itself; a new item has an unused key and
     * remote id.
     *
     * @param list<int> $ancestors
     */
    private function checkIdentity(ItemDraft $draft, string $path, array $ancestors, PlanRun $run): ?Item
    {
        if ($draft->id === null) {
            $this->checkNewItem($draft, $path, $run);

            return null;
        }

        $existing = $run->existing[$draft->id] ?? null;
        if (!$existing instanceof Item) {
            $run->problem($path.'.id', 'This item is not in the menu.');

            return null;
        }
        if (in_array($draft->id, $ancestors, true)) {
            $run->problem($path.'.id', 'An item cannot be inside itself.');
        } elseif (isset($run->keptIds[$draft->id])) {
            $run->problem($path.'.id', 'This item is in the tree twice.');
        }
        $run->keptIds[$draft->id] = true;

        if ($existing->kind !== $draft->kind) {
            $run->problem($path.'.kind', 'The kind of an item cannot change: delete it and add another.');
        }

        return $existing;
    }

    private function checkNewItem(ItemDraft $draft, string $path, PlanRun $run): void
    {
        if ($draft->key !== null) {
            if (isset($run->keys[$draft->key])) {
                $run->problem($path.'.key', 'This key is used twice.');
            }
            $run->keys[$draft->key] = true;
        }

        if ($draft->remoteId !== null) {
            if (trim($draft->remoteId) === '' || strlen($draft->remoteId) > 255) {
                $run->problem($path.'.remoteId', 'The remote id is between 1 and 255 characters.');
            } elseif (isset($run->remoteIds[$draft->remoteId])) {
                $run->problem($path.'.remoteId', 'This remote id is already used in the menu.');
            }
            $run->remoteIds[$draft->remoteId] = true;
        }
    }

    private function contentId(ItemDraft $draft, ?Item $existing, string $path, PlanRun $run): ?int
    {
        if ($draft->kind !== ItemKind::Content) {
            if ($draft->contentId !== null) {
                $run->problem($path.'.contentId', 'Only a content item points to a content.');
            }

            return null;
        }

        $contentId = $draft->contentId ?? $existing?->contentId;
        if ($contentId === null || $contentId < 1) {
            $run->problem($path.'.contentId', 'A content is required.');

            return null;
        }

        return $contentId;
    }

    /** A text that can be stored: every language has its code, and the text of each is no longer than `$max` characters. */
    private function storable(LocalizedText $text, string $path, PlanRun $run, int $max): LocalizedText
    {
        $expanded = $text->expandedTo($this->languages);
        if (isset($expanded->toArray()[LocalizedText::ANY])) {
            $run->problem($path, 'There is no language to write the text under.');

            return LocalizedText::empty();
        }
        foreach ($expanded->toArray() as $language => $value) {
            if (mb_strlen($value) > $max) {
                $run->problem($path, sprintf('The text in %s is longer than %d characters.', $language, $max));
            }
        }

        return $expanded;
    }
}
