<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Capability;

use InvalidArgumentException;
use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Preview;
use Masilia\Contracts\IbexaMenus\Exception\MenuNotFound;
use Masilia\Contracts\IbexaMenus\Exception\VersionConflict;
use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\MenuTree;
use Masilia\Contracts\IbexaMenus\Value\SaveResult;
use Masilia\IbexaMenus\Edit\TreeEdit;
use Masilia\IbexaMenus\Exchange\ContentReferences;
use Masilia\IbexaMenus\Language\Languages;
use Masilia\IbexaMenus\Language\MenuLanguages;
use Masilia\IbexaMenus\Scope\Scopes;
use Masilia\IbexaMenus\Security\MenuAccess;
use Masilia\IbexaMenus\Tree\TreePlanner;

/**
 * A capability that changes the items of a menu: the menu is read, the change is made to its tree, and the tree is saved with the version
 * it was read at (so that a menu changed meanwhile is refused, not overwritten). The rules are those of the service: `validate()` runs the
 * change down to the planner, and a call with a problem is answered to the model before anyone is asked to approve it.
 *
 * @internal
 */
abstract class AbstractMenuWriteCapability extends AbstractMenuCapability
{
    /** How many parents a preview lists before it says "and N more". */
    private const int PREVIEW_PARENTS = 5;

    public function __construct(
        MenuService $menus,
        Languages $languages,
        MenuAccess $access,
        protected readonly ContentReferences $references,
        private readonly Scopes $scopes,
    ) {
        parent::__construct($menus, $languages, $access);
    }

    final public function requires(): array
    {
        return [['masilia_menu', 'manage']];
    }

    /**
     * The tree after the change.
     *
     * @param list<ItemDraft>      $tree
     * @param array<string, mixed> $arguments
     * @param list<string>         $languages the languages of the scope of the menu: what a text for every language is written in
     *
     * @return list<ItemDraft>
     *
     * @throws InvalidArgumentException with what to tell the model
     */
    abstract protected function edit(array $tree, array $arguments, array $languages): array;

    /**
     * One line for the person who approves: what is done.
     *
     * @param list<ItemDraft>      $tree      before the change
     * @param array<string, mixed> $arguments
     */
    abstract protected function change(array $tree, array $arguments): string;

    /** @param array<string, mixed> $arguments */
    abstract protected function result(MenuTree $before, SaveResult $saved, array $arguments): CapabilityResult;

    /** @return list<string> */
    protected function notes(): array
    {
        return [];
    }

    final public function validate(array $arguments): ?string
    {
        try {
            $this->plan($arguments);
        } catch (InvalidArgumentException|MenuNotFound $e) {
            return $e->getMessage();
        }

        return null;
    }

    final public function preview(array $arguments): Preview
    {
        [$tree, $before, $after] = $this->plan($arguments);

        $rows = [
            ['Menu', sprintf('%s (id %d%s)', $tree->menu->name, $tree->menu->id, $tree->menu->type === null ? '' : ', '.$tree->menu->type)],
            ['Change', $this->change($before, $arguments)],
        ];
        $changed = $this->changedParents($before, $after);
        foreach (\array_slice($changed, 0, self::PREVIEW_PARENTS) as [$where, $was, $becomes]) {
            $rows[] = [$where, sprintf('%s → %s', $was, $becomes)];
        }
        $notes = $this->notes();
        if (\count($changed) > self::PREVIEW_PARENTS) {
            $notes[] = sprintf('and %d more place(s) in the menu change', \count($changed) - self::PREVIEW_PARENTS);
        }

        return new Preview($this->summary(), $rows, $notes);
    }

    final public function execute(array $arguments): CapabilityResult
    {
        try {
            [$tree, , $after] = $this->plan($arguments);
            $saved = $this->menus->saveTree($tree->menu->id, $after, $tree->version);
        } catch (VersionConflict) {
            return CapabilityResult::error('The menu was changed by someone else since it was read. Read it again with menu.tree and repeat the change.');
        } catch (InvalidArgumentException|MenuNotFound $e) {
            return CapabilityResult::error($e->getMessage());
        }

        return $this->result($tree, $saved, $arguments);
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array{0: MenuTree, 1: list<ItemDraft>, 2: list<ItemDraft>} the menu as read, its tree as drafts, and the tree after the change
     *
     * @throws InvalidArgumentException|MenuNotFound
     */
    private function plan(array $arguments): array
    {
        $tree = $this->menus->loadTree($this->menuId($arguments));
        // `requires()` only says that the user has the policy somewhere: it may be limited to the siteaccesses of other menus.
        if (!$this->access->canManage($tree->menu)) {
            throw new InvalidArgumentException(sprintf('You may not change the menu "%s": your role does not give you the menus of its site.', $tree->menu->name));
        }
        $before = TreeEdit::drafts($tree->items);
        // A text meant for every language is written in the languages of the scope of the menu, here as in the planner.
        $languages = (new MenuLanguages($this->languages, $this->scopes))->forScope($tree->menu->scope, $tree->menu->rootLocationId);
        $after = $this->edit($before, $arguments, $languages);
        (new TreePlanner($languages))->plan($tree->items, $after);

        return [$tree, $before, $after];
    }

    /**
     * The places of the tree where the children are not the same after the change, each as ["Under "Tools"", "A, B", "A, New, B"].
     *
     * @param list<ItemDraft> $before
     * @param list<ItemDraft> $after
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function changedParents(array $before, array $after): array
    {
        $was = [];
        $becomes = [];
        $this->children($before, 0, $was);
        $this->children($after, 0, $becomes);

        $changed = [];
        foreach (array_unique([...array_keys($was), ...array_keys($becomes)]) as $parent) {
            $from = $was[$parent] ?? [];
            $to = $becomes[$parent] ?? [];
            if ($from === $to) {
                continue;
            }
            $where = $parent === 0 ? 'Top level' : sprintf('Under "%s"', $this->label(TreeEdit::find($after, $parent) ?? TreeEdit::find($before, $parent) ?? throw new InvalidArgumentException('The tree changed while it was read.')));
            $changed[] = [$where, $this->names($from), $this->names($to)];
        }

        return $changed;
    }

    /**
     * @param list<ItemDraft>                             $drafts
     * @param array<int, list<array{0: ?int, 1: string}>> $map
     */
    private function children(array $drafts, int $parent, array &$map): void
    {
        $map[$parent] = array_map(fn (ItemDraft $draft): array => [$draft->id, $this->label($draft)], $drafts);
        foreach ($drafts as $draft) {
            if ($draft->id !== null && $draft->children !== []) {
                $this->children($draft->children, $draft->id, $map);
            }
        }
    }

    /** @param list<array{0: ?int, 1: string}> $items */
    private function names(array $items): string
    {
        return $items === [] ? '(nothing)' : implode(', ', array_map(static fn (array $item): string => $item[1], $items));
    }
}
