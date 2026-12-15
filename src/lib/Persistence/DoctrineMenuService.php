<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Persistence;

use Masilia\Contracts\IbexaMenus\Exception\DuplicateMenu;
use Masilia\Contracts\IbexaMenus\Exception\InvalidMenu;
use Masilia\Contracts\IbexaMenus\Exception\MenuNotFound;
use Masilia\Contracts\IbexaMenus\Exception\VersionConflict;
use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\Menu;
use Masilia\Contracts\IbexaMenus\Value\MenuDraft;
use Masilia\Contracts\IbexaMenus\Value\MenuTree;
use Masilia\Contracts\IbexaMenus\Value\Problem;
use Masilia\Contracts\IbexaMenus\Value\SaveResult;
use Masilia\IbexaMenus\Cache\MenuCacheInvalidator;
use Masilia\IbexaMenus\History\NoRevisions;
use Masilia\IbexaMenus\History\RevisionRecorder;
use Masilia\IbexaMenus\Language\Languages;
use Masilia\IbexaMenus\Language\MenuLanguages;
use Masilia\IbexaMenus\Persistence\Entity\ContainerMenuItem;
use Masilia\IbexaMenus\Persistence\Entity\ContentMenuItem;
use Masilia\IbexaMenus\Persistence\Entity\LinkMenuItem;
use Masilia\IbexaMenus\Persistence\Entity\Menu as MenuEntity;
use Masilia\IbexaMenus\Persistence\Entity\MenuItem;
use Masilia\IbexaMenus\Scope\Scopes;
use Masilia\IbexaMenus\Tree\PlannedItem;
use Masilia\IbexaMenus\Tree\TreePlanner;
use Masilia\IbexaMenus\Tree\TreeVersion;

/**
 * The menus, kept in the database. Everything that changes a menu goes through here: the rules are those of {@see TreePlanner}, the change
 * is made all or nothing, and the caches are told once it is committed.
 *
 * @internal
 */
final readonly class DoctrineMenuService implements MenuService
{
    public function __construct(
        private MenuRepository $repository,
        private Languages $languages,
        private MenuCacheInvalidator $caches,
        private Scopes $scopes,
        private RevisionRecorder $history = new NoRevisions(),
    ) {
    }

    public function listMenus(): array
    {
        $counts = $this->repository->itemCounts();

        return array_map(
            fn (MenuEntity $menu): Menu => $this->contract($menu, $counts[$menu->id() ?? 0] ?? 0),
            $this->repository->menus(),
        );
    }

    public function loadMenu(int $id): Menu
    {
        $menu = $this->find($id);

        return $this->contract($menu, $this->repository->itemCount($menu));
    }

    public function loadMenuByRemoteId(string $remoteId): Menu
    {
        $menu = $this->repository->menuByRemoteId($remoteId) ?? throw MenuNotFound::withRemoteId($remoteId);

        return $this->contract($menu, $this->repository->itemCount($menu));
    }

    public function findMenu(string $type, int $rootLocationId): ?Menu
    {
        // The menu of a site that has this root, if one was made for it; else the menu that only knows the root.
        $menu = null;
        foreach ($this->scopes->sitesOfRoot($rootLocationId) as $site) {
            $menu ??= $this->repository->menuByTypeAndScope($type, $site);
        }
        $menu ??= $this->repository->menuByTypeAndRoot($type, $rootLocationId);

        return $menu === null ? null : $this->contract($menu, $this->repository->itemCount($menu));
    }

    public function findMenuForScope(string $type, ?string $scope): ?Menu
    {
        $menu = $this->repository->menuByTypeAndScope($type, $scope);

        return $menu === null ? null : $this->contract($menu, $this->repository->itemCount($menu));
    }

    public function createMenu(MenuDraft $draft): Menu
    {
        $this->checkHeader($draft, null);
        if ($draft->remoteId !== null && $this->repository->menuByRemoteId($draft->remoteId) instanceof MenuEntity) {
            throw new InvalidMenu([new Problem('remoteId', 'This remote id is already used by another menu.')]);
        }

        $menu = $this->repository->transactional(function () use ($draft): MenuEntity {
            $menu = new MenuEntity($draft->name, $draft->type, $this->rootOf($draft), $draft->remoteId, $draft->scope);
            $this->repository->add($menu);
            $this->repository->flush();

            return $menu;
        });
        $this->caches->menusChanged();

        return $this->contract($menu, 0);
    }

    public function deleteMenu(int $id): void
    {
        $this->repository->transactional(function () use ($id): void {
            $menu = $this->findForUpdate($id);
            $items = $this->repository->items($menu);
            $this->history->forget($menu);

            // Items point to their parent and to the menu, and nothing cascades: the groups are let go of first, so that the rows
            // can be removed in any order.
            foreach ($items as $item) {
                $item->moveTo(null, $item->position());
            }
            $this->repository->flush();
            foreach ($items as $item) {
                $this->repository->remove($item);
            }
            $this->repository->remove($menu);
            $this->repository->flush();
        });
        $this->caches->menusChanged();
    }

    public function loadTree(int $menuId): MenuTree
    {
        $menu = $this->find($menuId);
        $rows = $this->repository->items($menu);
        $items = ItemTree::build($rows);
        $contract = $this->contract($menu, \count($rows));

        return new MenuTree($contract, TreeVersion::of($contract, $items), $items);
    }

    public function saveTree(int $menuId, array $items, string $baseVersion, ?MenuDraft $header = null): SaveResult
    {
        $headerChanged = false;
        /** @var array<string, int> $idMap */
        $idMap = $this->repository->transactional(function () use ($menuId, $items, $baseVersion, $header, &$headerChanged): array {
            // The menu is locked before anything else is read: two saves of one menu take turns, and the second reads what the first wrote
            // (so a save over a version that has just changed is refused, not written over it).
            $menu = $this->findForUpdate($menuId);
            $rows = $this->repository->items($menu);
            $current = ItemTree::build($rows);

            $actual = TreeVersion::of($this->contract($menu, \count($rows)), $current);
            if (!hash_equals($actual, $baseVersion)) {
                throw new VersionConflict($baseVersion, $actual);
            }

            $headerBefore = $this->headerOf($menu);
            if ($header instanceof MenuDraft) {
                $this->checkHeader($header, $menu);
                $root = $this->rootOf($header);
                $headerChanged = $header->type !== $menu->type() || $root !== $menu->rootLocationId() || $header->scope !== $menu->scope();
                $menu->change($header->name, $header->type, $root, $header->scope);
            }

            // A text meant for every language is written in the languages of the scope the menu has now (the one this save gives it, if it changes).
            $plan = (new TreePlanner((new MenuLanguages($this->languages, $this->scopes))->forScope($menu->scope(), $menu->rootLocationId())))->plan($current, $items);

            $idMap = $this->apply($menu, $rows, $plan->items, $plan->removedIds);

            // What the menu is now goes to the history with the save, or the save is not made.
            $rowsAfter = $this->repository->items($menu);
            $after = ItemTree::build($rowsAfter);
            $this->history->record($menu, $current, $after, $headerBefore, $this->headerOf($menu), $actual, TreeVersion::of($this->contract($menu, \count($rowsAfter)), $after));

            return $idMap;
        });

        if ($headerChanged) {
            $this->caches->menusChanged();
        }
        $this->caches->menuChanged($menuId);

        return new SaveResult($this->loadTree($menuId), $idMap);
    }

    /**
     * @param list<MenuItem>    $rows
     * @param list<PlannedItem> $planned
     * @param list<int>         $removedIds
     *
     * @return array<string, int> the `key` of each new item => its id
     */
    private function apply(MenuEntity $menu, array $rows, array $planned, array $removedIds): array
    {
        $byId = [];
        foreach ($rows as $row) {
            if ($row->id() !== null) {
                $byId[$row->id()] = $row;
            }
        }

        /** @var array<string, MenuItem> $created */
        $created = [];
        $this->write($menu, $planned, null, $byId, $created);

        // What leaves the tree is let go of before it is removed, so that no row points to a row that is removed first.
        $removed = [];
        foreach ($removedIds as $id) {
            $item = $byId[$id];
            $item->moveTo(null, 0);
            $removed[] = $item;
        }
        $this->repository->flush();
        foreach ($removed as $item) {
            $this->repository->remove($item);
        }
        $this->repository->flush();

        $idMap = [];
        foreach ($created as $key => $item) {
            $idMap[$key] = (int) $item->id();
        }

        return $idMap;
    }

    /**
     * @param list<PlannedItem>       $planned
     * @param array<int, MenuItem>    $byId
     * @param array<string, MenuItem> $created
     */
    private function write(MenuEntity $menu, array $planned, ?MenuItem $parent, array $byId, array &$created): void
    {
        foreach ($planned as $plan) {
            if ($plan->id !== null) {
                $item = $byId[$plan->id];
            } else {
                $item = $this->create($menu, $plan);
                $this->repository->add($item);
                if ($plan->key !== null) {
                    $created[$plan->key] = $item;
                }
            }

            $item->moveTo($parent, $plan->position);
            if ($item instanceof ContentMenuItem && $plan->contentId !== null) {
                $item->pointTo($plan->contentId);
            }
            $item->describe($plan->name, $plan->url, $plan->target, $plan->active);

            $this->write($menu, $plan->children, $item, $byId, $created);
        }
    }

    private function create(MenuEntity $menu, PlannedItem $plan): MenuItem
    {
        return match ($plan->kind) {
            ItemKind::Link => new LinkMenuItem($menu, null, $plan->position, $plan->remoteId),
            ItemKind::Container => new ContainerMenuItem($menu, null, $plan->position, $plan->remoteId),
            ItemKind::Content => new ContentMenuItem($menu, null, $plan->position, $plan->remoteId),
        };
    }

    /**
     * @param ?MenuEntity $existing the menu that is being changed (it does not clash with itself)
     *
     * @throws InvalidMenu
     * @throws DuplicateMenu
     */
    private function checkHeader(MenuDraft $draft, ?MenuEntity $existing): void
    {
        $problems = [];
        if (trim($draft->name) === '' || mb_strlen($draft->name) > 255) {
            $problems[] = new Problem('name', 'The name is required and has at most 255 characters.');
        }
        if ($draft->type !== null && (trim($draft->type) === '' || mb_strlen($draft->type) > 255)) {
            $problems[] = new Problem('type', 'The type is between 1 and 255 characters.');
        }
        if ($draft->scope !== null && (trim($draft->scope) === '' || !$this->scopes->isKnown($draft->scope))) {
            $problems[] = new Problem('scope', 'The menu is for a site or a siteaccess that does not exist.');
        }
        // The root of a menu that has a scope is the one of its siteaccesses: what the draft says of it is not looked at.
        if ($draft->scope === null && $draft->rootLocationId !== null && $draft->rootLocationId < 1) {
            $problems[] = new Problem('rootLocationId', 'The root must be a location.');
        }
        if ($problems !== []) {
            throw new InvalidMenu($problems);
        }

        if ($draft->type === null) {
            return;
        }
        if ($draft->scope !== null) {
            $other = $this->repository->menuByTypeAndScope($draft->type, $draft->scope);
            if ($other instanceof MenuEntity && $other->id() !== $existing?->id()) {
                throw new DuplicateMenu($draft->type, null, $draft->scope);
            }
        } elseif ($draft->rootLocationId !== null) {
            $other = $this->repository->menuByTypeAndRoot($draft->type, $draft->rootLocationId);
            if ($other instanceof MenuEntity && $other->id() !== $existing?->id()) {
                throw new DuplicateMenu($draft->type, $draft->rootLocationId);
            }
        } else {
            // A menu for every site: the unique key does not see two NULL scopes, so the code does.
            $other = $this->repository->menuByTypeAndScope($draft->type, null);
            if ($other instanceof MenuEntity && $other->id() !== $existing?->id()) {
                throw new DuplicateMenu($draft->type, null);
            }
        }
    }

    /** The root that is stored: the one of the scope, which the siteaccesses of the scope have; the root of the draft for a menu without a scope. */
    private function rootOf(MenuDraft $draft): ?int
    {
        return $draft->scope !== null ? $this->scopes->rootOf($draft->scope) : $draft->rootLocationId;
    }

    private function find(int $id): MenuEntity
    {
        return $this->repository->menu($id) ?? throw MenuNotFound::withId($id);
    }

    /** @return array{name: string, type: ?string, scope: ?string} what the history keeps of the settings of a menu */
    private function headerOf(MenuEntity $menu): array
    {
        return ['name' => $menu->name(), 'type' => $menu->type(), 'scope' => $menu->scope()];
    }

    /** The menu with its row locked for the rest of the transaction. */
    private function findForUpdate(int $id): MenuEntity
    {
        return $this->repository->menuForUpdate($id) ?? throw MenuNotFound::withId($id);
    }

    private function contract(MenuEntity $menu, int $itemCount): Menu
    {
        return new Menu((int) $menu->id(), $menu->remoteId(), $menu->name(), $menu->type(), $menu->rootLocationId(), $itemCount, $menu->scope());
    }
}
