<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Exchange;

use Masilia\Contracts\IbexaMenus\Exception\InvalidMenu;
use Masilia\Contracts\IbexaMenus\Exception\MenuNotFound;
use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\Menu;
use Masilia\Contracts\IbexaMenus\Value\MenuDraft;
use Masilia\Contracts\IbexaMenus\Value\Problem;
use Masilia\IbexaMenus\Language\Languages;
use Masilia\IbexaMenus\Language\MenuLanguages;
use Masilia\IbexaMenus\Scope\Scopes;
use Masilia\IbexaMenus\Tree\TreePlanner;
use Throwable;

/**
 * A file of `masilia-menus/1` into the menus. Every menu is read and checked first, with the rules of the service, so that a dry run says
 * what a real run does and an error has its path in the file; then the menus are written one by one through the menu service.
 *
 *  - a menu is the one that has the same `remote_id`, else the one of the same type for the same scope (or site); no match creates it;
 *  - a menu that the file gives a location and no scope (a file of before the scopes) is given the one site that has this location, unless
 *    that site has a menu of the type already or no site has it (then it stays a menu of its location);
 *  - its items replace those of the menu (an item with the `remote_id` of one of its items is that item), unless the file has no `items`;
 *  - a menu that is already what the file says is left alone, and is not rewritten.
 *
 * With `strict`, one menu that cannot be imported refuses the whole file: nothing is written.
 *
 * @internal
 */
final readonly class MenuImporter
{
    public function __construct(
        private MenuService $menus,
        private DocumentMapper $documents,
        private MenuExporter $exporter,
        private Languages $languages,
        private Scopes $scopes,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data the decoded file
     *
     * @throws InvalidMenu when the file is not a file of menus at all
     */
    public function import(array $data, bool $dryRun = false, bool $strict = false): ImportReport
    {
        if (($data['format'] ?? null) !== MenuExporter::FORMAT) {
            throw new InvalidMenu([new Problem('format', sprintf('The file is not a file of menus: "format" must be "%s".', MenuExporter::FORMAT))]);
        }
        $menus = $data['menus'] ?? null;
        if (!\is_array($menus) || !array_is_list($menus)) {
            throw new InvalidMenu([new Problem('menus', 'The menus are a list.')]);
        }

        /** @var array<int, PlannedMenu> $planned */
        $planned = [];
        /** @var array<int, MenuOutcome> $outcomes */
        $outcomes = [];
        foreach ($menus as $index => $menu) {
            try {
                $planned[$index] = $this->plan(\is_array($menu) ? $menu : []);
            } catch (InvalidMenu $e) {
                $outcomes[$index] = new MenuOutcome($this->label($menu), ImportAction::Failed, null, array_map(
                    static fn ($problem): string => sprintf('menus.%d.%s: %s', $index, $problem->path, $problem->message),
                    $e->problems,
                ));
            }
        }

        $refused = $strict && $outcomes !== [];
        foreach ($planned as $index => $plan) {
            $name = $plan->header->name;
            if (!$plan->changed) {
                $outcomes[$index] = new MenuOutcome($name, ImportAction::Unchanged, $plan->existing?->id);
            } elseif ($refused) {
                $outcomes[$index] = new MenuOutcome($name, ImportAction::Skipped, $plan->existing?->id);
            } elseif ($dryRun) {
                $outcomes[$index] = new MenuOutcome($name, $plan->existing === null ? ImportAction::Created : ImportAction::Updated, $plan->existing?->id);
            } else {
                $outcomes[$index] = $this->write($plan, $index);
            }
        }
        ksort($outcomes);

        return new ImportReport(array_values($outcomes), $dryRun);
    }

    /**
     * @param array<array-key, mixed> $menu
     *
     * @throws InvalidMenu
     */
    private function plan(array $menu): PlannedMenu
    {
        $document = MenuDocument::fromArray($menu);
        $existing = $this->find($document);
        $header = $this->withSite($this->documents->header($document, $existing), $existing);
        $tree = $existing === null ? null : $this->menus->loadTree($existing->id);
        $current = $tree->items ?? [];
        $items = $this->documents->items($document, $tree);

        // The rules of the service, now: a dry run has to refuse what a real run refuses.
        (new TreePlanner((new MenuLanguages($this->languages, $this->scopes))->forScope($header->scope, $header->rootLocationId)))->plan($current, $items);

        return new PlannedMenu(
            $header,
            $existing,
            $items,
            $tree?->version,
            $existing === null || $this->differs($existing, $header, $document, $current, $existing->name),
        );
    }

    /** A menu of before the scopes is given the site that has its location, when that is one site and it is free. */
    private function withSite(MenuDraft $header, ?Menu $existing): MenuDraft
    {
        if ($header->scope !== null || $header->rootLocationId === null || $header->type === null) {
            return $header;
        }
        $sites = $this->scopes->sitesOfRoot($header->rootLocationId);
        if (\count($sites) !== 1) {
            return $header;
        }
        $other = $this->menus->findMenuForScope($header->type, $sites[0]);
        if ($other !== null && $other->id !== $existing?->id) {
            return $header;
        }

        return new MenuDraft($header->name, $header->type, null, $header->remoteId, $sites[0]);
    }

    /** The menu the file means: by remote id, else by type and site; null when there is none (it is to be created). */
    private function find(MenuDocument $document): ?Menu
    {
        $remoteId = $document->get('remote_id');
        if (\is_string($remoteId) && $remoteId !== '') {
            try {
                return $this->menus->loadMenuByRemoteId($remoteId);
            } catch (MenuNotFound) {
            }
        }

        $draft = $this->documents->header($document);

        if ($draft->type === null) {
            return null;
        }
        if ($draft->scope !== null) {
            return $this->menus->findMenuForScope($draft->type, $draft->scope);
        }

        return $draft->rootLocationId !== null ? $this->menus->findMenu($draft->type, $draft->rootLocationId) : null;
    }

    /**
     * Whether the file says something else than the menu has. A text given for every language at once is counted as a change (it is not
     * written the same way): the cost is a rewrite that changes nothing.
     *
     * @param list<Item> $items
     */
    private function differs(Menu $existing, MenuDraft $header, MenuDocument $document, array $items, string $menuName): bool
    {
        // The root of a menu with a scope follows from the scope: only a menu without one is compared by its root.
        if ([$header->name, $header->type, $header->scope] !== [$existing->name, $existing->type, $existing->scope]
            || ($header->scope === null && $header->rootLocationId !== $existing->rootLocationId)) {
            return true;
        }
        if ($document->items === null) {
            return false;
        }
        $warnings = [];

        return $this->canonical($document->items) !== $this->canonical($this->exporter->items($items, $menuName, $warnings));
    }

    /**
     * @param array<mixed> $items
     *
     * @return list<mixed>
     */
    private function canonical(array $items): array
    {
        $out = [];
        foreach ($items as $item) {
            if (!\is_array($item)) {
                $out[] = $item;
                continue;
            }
            $children = $item['children'] ?? [];
            $out[] = [
                'remote_id' => $item['remote_id'] ?? null,
                'kind' => $item['kind'] ?? null,
                'name' => $this->text($item['name'] ?? null),
                'url' => $this->text($item['url'] ?? null),
                'target' => $item['target'] ?? null,
                'active' => $item['active'] ?? true,
                'content' => \is_array($item['content'] ?? null) ? array_intersect_key($item['content'], ['remote_id' => 1, 'id' => 1]) : null,
                'children' => $this->canonical(\is_array($children) ? $children : []),
            ];
        }

        return $out;
    }

    /** @return array<array-key, mixed> */
    private function text(mixed $text): array
    {
        if (\is_string($text)) {
            return ['*' => $text];
        }
        if (!\is_array($text)) {
            return [];
        }
        ksort($text);

        return $text;
    }

    private function write(PlannedMenu $plan, int $index): MenuOutcome
    {
        $name = $plan->header->name;
        $created = null;
        try {
            if ($plan->existing === null) {
                $created = $this->menus->createMenu($plan->header);
                if ($plan->items !== []) {
                    $this->menus->saveTree($created->id, $plan->items, $this->menus->loadTree($created->id)->version);
                }

                return new MenuOutcome($name, ImportAction::Created, $created->id);
            }

            if ($plan->version === null) {
                throw MenuNotFound::withId($plan->existing->id);
            }
            $this->menus->saveTree($plan->existing->id, $plan->items, $plan->version, $plan->header);

            return new MenuOutcome($name, ImportAction::Updated, $plan->existing->id);
        } catch (Throwable $e) {
            // A menu made for this import is not left half-made.
            if ($created !== null) {
                try {
                    $this->menus->deleteMenu($created->id);
                } catch (Throwable) {
                }
            }

            return new MenuOutcome($name, ImportAction::Failed, $plan->existing?->id, [sprintf('menus.%d: %s', $index, $e->getMessage())]);
        }
    }

    private function label(mixed $menu): string
    {
        return \is_array($menu) && \is_string($menu['name'] ?? null) ? $menu['name'] : '(a menu without a name)';
    }
}
