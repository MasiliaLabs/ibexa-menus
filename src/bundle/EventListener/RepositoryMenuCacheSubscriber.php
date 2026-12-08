<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMenus\EventListener;

use Ibexa\Contracts\Core\Repository\Events\Content\DeleteContentEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\DeleteTranslationEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\HideContentEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\PublishVersionEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\RevealContentEvent;
use Ibexa\Contracts\Core\Repository\Events\Content\UpdateContentMetadataEvent;
use Ibexa\Contracts\Core\Repository\Events\Location\DeleteLocationEvent;
use Ibexa\Contracts\Core\Repository\Events\Location\HideLocationEvent;
use Ibexa\Contracts\Core\Repository\Events\Location\MoveSubtreeEvent;
use Ibexa\Contracts\Core\Repository\Events\Location\SwapLocationEvent;
use Ibexa\Contracts\Core\Repository\Events\Location\UnhideLocationEvent;
use Ibexa\Contracts\Core\Repository\Events\Location\UpdateLocationEvent;
use Ibexa\Contracts\Core\Repository\Events\Section\AssignSectionEvent;
use Ibexa\Contracts\Core\Repository\Events\Section\AssignSectionToSubtreeEvent;
use Ibexa\Contracts\Core\Repository\Events\Trash\RecoverEvent;
use Ibexa\Contracts\Core\Repository\Events\Trash\TrashEvent;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Masilia\IbexaMenus\Cache\MenuCacheInvalidator;
use Masilia\IbexaMenus\HttpCache\AffectedMenus;
use Masilia\IbexaMenus\HttpCache\NameChangeDetector;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * When a content or a location that a menu shows changes in the repository, the pages that show the menu are purged from the HTTP cache.
 * (The pool of the package follows by itself: its entries carry the tags that Ibexa invalidates.) A content is found by the items that
 * point to it; a change of a location is taken for a change of the menu of its site.
 *
 * @internal
 */
final readonly class RepositoryMenuCacheSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private AffectedMenus $affected,
        private MenuCacheInvalidator $caches,
        private NameChangeDetector $names,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            PublishVersionEvent::class => 'onPublishVersion',
            UpdateContentMetadataEvent::class => 'onContentEvent',
            DeleteContentEvent::class => 'onContentEvent',
            HideContentEvent::class => 'onContentEvent',
            RevealContentEvent::class => 'onContentEvent',
            DeleteTranslationEvent::class => 'onContentEvent',
            AssignSectionEvent::class => 'onContentEvent',
            AssignSectionToSubtreeEvent::class => 'onLocationEvent',
            MoveSubtreeEvent::class => 'onLocationEvent',
            HideLocationEvent::class => 'onLocationEvent',
            UnhideLocationEvent::class => 'onLocationEvent',
            TrashEvent::class => 'onLocationEvent',
            RecoverEvent::class => 'onLocationEvent',
            SwapLocationEvent::class => 'onLocationEvent',
            DeleteLocationEvent::class => 'onLocationEvent',
            UpdateLocationEvent::class => 'onLocationEvent',
        ];
    }

    public function onPublishVersion(PublishVersionEvent $event): void
    {
        if ($this->names->changed($event->getContent())) {
            $this->contentChanged([$event->getContent()->getId()]);
        }
    }

    public function onContentEvent(UpdateContentMetadataEvent|DeleteContentEvent|HideContentEvent|RevealContentEvent|DeleteTranslationEvent|AssignSectionEvent $event): void
    {
        $this->contentChanged([$event->getContentInfo()->getId()]);
    }

    public function onLocationEvent(AssignSectionToSubtreeEvent|MoveSubtreeEvent|HideLocationEvent|UnhideLocationEvent|TrashEvent|RecoverEvent|SwapLocationEvent|DeleteLocationEvent|UpdateLocationEvent $event): void
    {
        /** @var list<Location> $locations */
        $locations = match (true) {
            $event instanceof SwapLocationEvent => [$event->getLocation1(), $event->getLocation2()],
            $event instanceof MoveSubtreeEvent => [$event->getLocation(), $event->getNewParentLocation()],
            $event instanceof RecoverEvent => array_filter([$event->getLocation(), $event->getNewParentLocation()]),
            default => [$event->getLocation()],
        };

        $ids = [];
        foreach ($locations as $location) {
            foreach ($location->getPath() as $id) {
                $ids[(int) $id] = (int) $id;
            }
        }

        $this->invalidate($this->affected->bySiteRoot(array_values($ids)));
    }

    /** @param list<int> $contentIds */
    private function contentChanged(array $contentIds): void
    {
        $this->invalidate($this->affected->byContent($contentIds));
    }

    /** @param list<int> $menuIds */
    private function invalidate(array $menuIds): void
    {
        foreach (array_unique($menuIds) as $menuId) {
            $this->caches->menuChanged($menuId);
        }
    }
}
