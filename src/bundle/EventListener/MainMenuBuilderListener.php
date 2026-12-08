<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMenus\EventListener;

use Ibexa\AdminUi\Menu\Event\ConfigureMenuEvent;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Knp\Menu\ItemInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * "Menus" in the Content group of the Ibexa sidebar, for those who may see the menus.
 *
 * @internal
 */
final readonly class MainMenuBuilderListener implements EventSubscriberInterface
{
    public const string ITEM = 'main__content__masilia_menus';

    public function __construct(private AuthorizationCheckerInterface $authorization)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [ConfigureMenuEvent::MAIN_MENU => 'onMainMenuBuild'];
    }

    public function onMainMenuBuild(ConfigureMenuEvent $event): void
    {
        $content = $event->getMenu()->getChild('main__content');
        if (!$content instanceof ItemInterface || !$this->authorization->isGranted(new Attribute('masilia_menu', 'view'))) {
            return;
        }

        $content->addChild(self::ITEM, ['route' => 'masilia.ibexa_menus.list'])
            ->setLabel('menu.menus')
            ->setExtra('translation_domain', 'masilia_ibexa_menus')
            ->setExtra('icon', 'hierarchy-site-map')
            ->setExtra('routes', ['edit' => 'masilia.ibexa_menus.edit'])
            ->setExtra('orderNumber', 60);
    }
}
