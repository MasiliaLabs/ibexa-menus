<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\History;

use DateTimeImmutable;
use Masilia\IbexaMenus\Persistence\Entity\Menu;
use Masilia\IbexaMenus\Persistence\Entity\MenuRevision;
use Masilia\IbexaMenus\Persistence\MenuRepository;

/**
 * Writes the history of a menu in the same transaction as its save. The first time a menu is saved after the history was turned on, the state
 * before the save is written first (the baseline: a revision nobody made, so that the first save can be undone); then the state after, with
 * who saved it and what changed. A save that changed nothing writes nothing. Only the last `history_size` revisions are kept.
 *
 * @internal
 */
final readonly class RepositoryRevisionRecorder implements RevisionRecorder
{
    public function __construct(
        private MenuRepository $repository,
        private HistorySettings $settings,
        private RevisionAuthors $authors,
    ) {
    }

    public function record(Menu $menu, array $before, array $after, array $headerBefore, array $headerAfter, string $versionBefore, string $versionAfter): void
    {
        $size = $this->settings->size();
        if ($size < 1) {
            return;
        }

        $summary = RevisionSummary::between($before, $after, $headerBefore !== $headerAfter);
        if (RevisionSummary::isEmpty($summary)) {
            return;
        }

        $now = new DateTimeImmutable();
        if ($this->repository->revisionIds($menu) === []) {
            $this->repository->addRevision(new MenuRevision(
                $menu,
                $now,
                null,
                $versionBefore,
                self::json(['added' => 0, 'removed' => 0, 'moved' => 0, 'changed' => 0, 'header' => false]),
                self::json($headerBefore),
                RevisionTree::encode($before),
            ));
        }
        $this->repository->addRevision(new MenuRevision($menu, $now, $this->authors->currentId(), $versionAfter, self::json($summary), self::json($headerAfter), RevisionTree::encode($after)));
        $this->repository->flush();

        $surplus = \array_slice($this->repository->revisionIds($menu), $size);
        if ($surplus !== []) {
            $this->repository->removeRevisions($menu, $surplus);
        }
    }

    public function forget(Menu $menu): void
    {
        $this->repository->removeRevisions($menu, null);
    }

    /** @param array<string, mixed> $data */
    private static function json(array $data): string
    {
        return json_encode($data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }
}
