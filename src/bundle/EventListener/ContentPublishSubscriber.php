<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMenus\EventListener;

use Ibexa\Contracts\Core\Repository\Events\Content\PublishVersionEvent;
use Masilia\IbexaMenus\Placement\FieldPlacements;
use Masilia\IbexaMenus\Placement\PlacementSynchronizer;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Throwable;

/**
 * A content is published: the menus follow what its field `menuitem` says. An error is logged and never reaches the editor: the content
 * is published already.
 *
 * @internal
 */
final readonly class ContentPublishSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private FieldPlacements $fields,
        private PlacementSynchronizer $synchronizer,
        private LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [PublishVersionEvent::class => 'onPublishVersion'];
    }

    public function onPublishVersion(PublishVersionEvent $event): void
    {
        try {
            $content = $event->getContent();

            // Only the main language says where the content is: publishing another translation changes no placement.
            $translations = $event->getTranslations();
            if ($translations !== [] && !\in_array($content->getContentInfo()->mainLanguageCode, $translations, true)) {
                return;
            }

            $desired = $this->fields->of($content);
            $previous = $this->fields->previous($content);
            if ($desired === [] && ($previous === null || $previous === [])) {
                return;
            }

            $this->synchronizer->sync($content->getContentInfo()->getId(), $desired, $previous);
        } catch (Throwable $e) {
            $this->logger->warning('The menus could not follow a published content: {message}', ['message' => $e->getMessage(), 'exception' => $e]);
        }
    }
}
