<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Placement;

use Masilia\Contracts\IbexaMenus\Exception\MenuNotFound;
use Masilia\Contracts\IbexaMenus\Exception\VersionConflict;
use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\MenuTree;
use Masilia\Contracts\IbexaMenus\Value\Placement;
use Masilia\IbexaMenus\HttpCache\AffectedMenus;
use Masilia\IbexaMenus\Security\MenuAccess;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Puts the menus in line with the placements of a content that was published (or with its deletion). Each menu is its own transaction
 * (`saveTree`); a failure in one is logged and the others still go on, because the publish of the content has already happened and must
 * not fail for a menu.
 *
 * A menu is changed only when the user who publishes may place a page in it (`masilia_menu/place`, or `manage`, for the siteaccesses of the
 * menu). This is the real guard: the form of the field only offers those menus, and a form can be forged. A menu the user may not place in
 * is left as it is, whatever the content says of it: a page that is in the menus of two sites, edited by an editor of one of them, keeps
 * its place in the other.
 *
 * @internal
 */
final readonly class PlacementSynchronizer
{
    /** The tree is read again once when somebody saved the menu between the read and the write. */
    private const int ATTEMPTS = 2;

    public function __construct(
        private MenuService $menus,
        private PlacementPlanner $planner,
        private AffectedMenus $affected,
        private LoggerInterface $logger,
        private MenuAccess $access,
    ) {
    }

    /**
     * @param list<Placement>      $desired  the placements of the version that was published
     * @param list<Placement>|null $previous the placements of the version that it replaced; null when there is none
     */
    public function sync(int $contentId, array $desired, ?array $previous): void
    {
        $desiredBy = $this->byMenu($desired);
        $previousBy = $previous === null ? null : $this->byMenu($previous);

        $menuIds = array_keys($desiredBy + ($previousBy ?? []));
        foreach ($menuIds as $menuId) {
            $this->apply(
                $menuId,
                fn (MenuTree $tree): ?array => $this->planner->plan($contentId, $tree->items, $desiredBy[$menuId] ?? [], $previousBy === null ? null : ($previousBy[$menuId] ?? [])),
                $contentId,
            );
        }
    }

    /** The content is deleted: no menu keeps an item for it. */
    public function forget(int $contentId): void
    {
        foreach ($this->affected->byContent([$contentId]) as $menuId) {
            $this->apply($menuId, fn (MenuTree $tree): ?array => $this->planner->withoutContent($contentId, $tree->items));
        }
    }

    /**
     * @param list<Placement> $placements
     *
     * @return array<int, list<Placement>>
     */
    private function byMenu(array $placements): array
    {
        $by = [];
        foreach ($placements as $placement) {
            $by[$placement->menuId][] = $placement;
        }

        return $by;
    }

    /**
     * @param callable(MenuTree): (list<ItemDraft>|null) $plan
     * @param int|null                                   $placeFor the content that is placed, when the user has to be allowed to place it (null: the content is deleted)
     */
    private function apply(int $menuId, callable $plan, ?int $placeFor = null): void
    {
        try {
            for ($attempt = 1; $attempt <= self::ATTEMPTS; ++$attempt) {
                $tree = $this->menus->loadTree($menuId);
                if ($placeFor !== null && !$this->access->canPlace($tree->menu)) {
                    $this->logger->info('The placement of the content {content} in the menu {menu} was left as it is: the user may not place pages in this menu.', ['content' => $placeFor, 'menu' => $menuId]);

                    return;
                }
                $drafts = $plan($tree);
                if ($drafts === null) {
                    return;
                }

                try {
                    $this->menus->saveTree($menuId, $drafts, $tree->version);

                    return;
                } catch (VersionConflict) {
                    // Read the menu again and plan again.
                }
            }
            $this->logger->warning('The menu {menu} changed while a content was being placed in it; the placement was not applied.', ['menu' => $menuId]);
        } catch (MenuNotFound) {
            // The placement points to a menu that was deleted: nothing to put the content in.
            $this->logger->debug('The menu {menu} of a placement does not exist.', ['menu' => $menuId]);
        } catch (Throwable $e) {
            $this->logger->warning('The menu {menu} could not follow the placement of a content: {message}', ['menu' => $menuId, 'message' => $e->getMessage(), 'exception' => $e]);
        }
    }
}
