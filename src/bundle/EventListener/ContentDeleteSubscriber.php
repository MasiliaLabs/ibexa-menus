<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMenus\EventListener;

use Ibexa\Contracts\Core\Repository\Events\Content\DeleteContentEvent;
use Ibexa\Contracts\Core\Repository\Events\Trash\DeleteTrashItemEvent;
use Ibexa\Contracts\Core\Repository\Events\Trash\EmptyTrashEvent;
use Ibexa\Contracts\Core\Repository\Values\Content\Trash\TrashItemDeleteResult;
use Masilia\IbexaMenus\Placement\PlacementSynchronizer;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Throwable;

/**
 * A content is deleted for good (not trashed: a trashed content keeps its items, which the resolver skips, and they work again when it is
 * recovered): the menus lose its items. An error is logged and never breaks the delete.
 *
 * @internal
 */
final readonly class ContentDeleteSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private PlacementSynchronizer $synchronizer,
        private LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            DeleteContentEvent::class => 'onDeleteContent',
            DeleteTrashItemEvent::class => 'onDeleteTrashItem',
            EmptyTrashEvent::class => 'onEmptyTrash',
        ];
    }

    public function onDeleteContent(DeleteContentEvent $event): void
    {
        $this->forget($event->getContentInfo()->getId());
    }

    public function onDeleteTrashItem(DeleteTrashItemEvent $event): void
    {
        $this->forgetRemoved($event->getResult());
    }

    public function onEmptyTrash(EmptyTrashEvent $event): void
    {
        foreach ($event->getResultList() as $result) {
            $this->forgetRemoved($result);
        }
    }

    /** A trash item whose content still has another location is not a deleted content. */
    private function forgetRemoved(TrashItemDeleteResult $result): void
    {
        if ($result->contentRemoved) {
            $this->forget($result->contentId);
        }
    }

    private function forget(int $contentId): void
    {
        try {
            $this->synchronizer->forget($contentId);
        } catch (Throwable $e) {
            $this->logger->warning('The menus could not forget a deleted content: {message}', ['message' => $e->getMessage(), 'exception' => $e]);
        }
    }
}
