<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\History;

use JsonException;
use Masilia\Contracts\IbexaMenus\Exception\MenuNotFound;
use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\Contracts\IbexaMenus\Value\SaveResult;
use Masilia\IbexaMenus\Persistence\MenuRepository;
use UnexpectedValueException;

/**
 * The history of a menu, to read and to go back in. Restoring puts the **items** of an earlier revision back, as a save like any other: the
 * same rules, the version the editor read, and a new revision that says what the restore changed. The settings of the menu (name, type, site)
 * are not restored: they may have changed for reasons that the items do not follow, and a site is a right of its own.
 *
 * @internal
 */
final readonly class MenuHistory
{
    public function __construct(
        private MenuService $menus,
        private MenuRepository $repository,
        private RevisionAuthors $authors,
    ) {
    }

    /**
     * @return list<RevisionInfo> newest first
     *
     * @throws MenuNotFound
     */
    public function revisions(int $menuId): array
    {
        $tree = $this->menus->loadTree($menuId);
        $menu = $this->repository->menu($menuId) ?? throw MenuNotFound::withId($menuId);
        $rows = $this->repository->revisionRows($menu);

        $names = $this->authors->names(array_values(array_unique(array_filter(array_column($rows, 'userId'), static fn (?int $id): bool => $id !== null))));

        return array_map(function (array $row) use ($tree, $names): RevisionInfo {
            $summary = json_decode($row['summary'], true);
            $summary = \is_array($summary) ? $summary : [];

            return new RevisionInfo(
                $row['id'],
                $row['createdAt'],
                $row['userId'],
                $row['userId'] === null ? null : ($names[$row['userId']] ?? null),
                [
                    'added' => (int) ($summary['added'] ?? 0),
                    'removed' => (int) ($summary['removed'] ?? 0),
                    'moved' => (int) ($summary['moved'] ?? 0),
                    'changed' => (int) ($summary['changed'] ?? 0),
                    'header' => ($summary['header'] ?? false) === true,
                ],
                $row['userId'] === null,
                hash_equals($tree->version, $row['version']),
            );
        }, $rows);
    }

    /**
     * @param string $baseVersion the version of the menu that the editor read: a menu changed since is refused, as by any save
     *
     * @throws MenuNotFound
     * @throws RevisionNotFound
     */
    public function restore(int $menuId, int $revisionId, string $baseVersion): SaveResult
    {
        $menu = $this->repository->menu($menuId) ?? throw MenuNotFound::withId($menuId);
        $revision = $this->repository->revision($revisionId);
        if ($revision === null || $revision->menu() !== $menu) {
            throw RevisionNotFound::withId($revisionId);
        }

        $kinds = [];
        $this->kinds($this->menus->loadTree($menuId)->items, $kinds);

        return $this->menus->saveTree($menuId, $this->drafts($this->decode($revision->tree()), $kinds), $baseVersion);
    }

    /**
     * @param list<Item>         $items
     * @param array<int, string> $kinds the kind of each item of the menu, by id
     */
    private function kinds(array $items, array &$kinds): void
    {
        foreach ($items as $item) {
            $kinds[$item->id] = $item->kind->value;
            $this->kinds($item->children, $kinds);
        }
    }

    /** @return list<array<string, mixed>> */
    private function decode(string $json): array
    {
        try {
            $tree = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new UnexpectedValueException('The tree of this revision cannot be read.', 0, $e);
        }
        if (!\is_array($tree) || !array_is_list($tree)) {
            throw new UnexpectedValueException('The tree of this revision cannot be read.');
        }

        return $tree;
    }

    /**
     * What a restore saves: an item that is still in the menu is kept (it keeps its id, so what points at it still does); one that is gone is
     * made again, with the remote id it had unless another item has it now (then it gets a new one).
     *
     * @param list<array<string, mixed>> $nodes
     * @param array<int, string>         $kinds
     *
     * @return list<ItemDraft>
     */
    private function drafts(array $nodes, array $kinds): array
    {
        return array_map(function (array $node) use ($kinds): ItemDraft {
            $id = isset($node['id']) && \is_int($node['id']) ? $node['id'] : null;
            $kind = ItemKind::from((string) $node['kind']);
            $kept = $id !== null && ($kinds[$id] ?? null) === $kind->value;
            $remoteId = isset($node['remoteId']) && \is_string($node['remoteId']) && $node['remoteId'] !== '' ? $node['remoteId'] : null;

            return new ItemDraft(
                $kind,
                LocalizedText::of($this->texts($node['name'] ?? [])),
                LocalizedText::of($this->texts($node['url'] ?? [])),
                isset($node['target']) && \is_string($node['target']) ? $node['target'] : null,
                ($node['active'] ?? true) === true,
                isset($node['contentId']) && \is_int($node['contentId']) ? $node['contentId'] : null,
                $kept ? $id : null,
                $kept ? null : 'restored-'.($id ?? bin2hex(random_bytes(4))),
                $kept || $remoteId === null || $this->repository->itemRemoteIdTaken($remoteId) ? null : $remoteId,
                $this->drafts(\is_array($node['children'] ?? null) ? array_values($node['children']) : [], $kinds),
            );
        }, $nodes);
    }

    /** @return array<string, string> */
    private function texts(mixed $texts): array
    {
        if (!\is_array($texts)) {
            return [];
        }

        $kept = [];
        foreach ($texts as $language => $text) {
            if (\is_string($text)) {
                $kept[(string) $language] = $text;
            }
        }

        return $kept;
    }
}
