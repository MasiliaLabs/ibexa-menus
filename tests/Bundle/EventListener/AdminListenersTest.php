<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Bundle\EventListener;

use Ibexa\AdminUi\Menu\Event\ConfigureMenuEvent;
use Knp\Menu\ItemInterface;
use Knp\Menu\MenuFactory;
use Masilia\Bundle\IbexaMenus\EventListener\CsrfTokenSubscriber;
use Masilia\Bundle\IbexaMenus\EventListener\MainMenuBuilderListener;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class AdminListenersTest extends TestCase
{
    private function menu(bool $granted, bool $withContent = true): ItemInterface
    {
        $authorization = $this->createStub(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')->willReturnCallback(static fn (mixed $attribute): bool => $granted && $attribute->module === 'masilia_menu' && $attribute->function === 'view');
        $menu = (new MenuFactory())->createItem('root');
        if ($withContent) {
            $menu->addChild('main__content');
        }
        (new MainMenuBuilderListener($authorization))->onMainMenuBuild(new ConfigureMenuEvent(new MenuFactory(), $menu));

        return $menu;
    }

    public function testTheEntryIsInTheContentGroupForThoseWhoMaySeeTheMenus(): void
    {
        $item = $this->menu(true)->getChild('main__content')?->getChild(MainMenuBuilderListener::ITEM);

        self::assertNotNull($item);
        self::assertSame('main__content__masilia_menus', $item->getName());
        self::assertSame(['edit' => 'masilia.ibexa_menus.edit'], $item->getExtra('routes'), 'The entry stays selected on the page of a menu.');
        self::assertSame('menu.menus', $item->getLabel());
        self::assertSame('masilia_ibexa_menus', $item->getExtra('translation_domain'));
        self::assertSame('hierarchy-site-map', $item->getExtra('icon'));
    }

    public function testThereIsNoEntryWithoutThePolicyOrWithoutTheContentGroup(): void
    {
        self::assertNull($this->menu(false)->getChild('main__content')?->getChild(MainMenuBuilderListener::ITEM));
        self::assertNull($this->menu(true, false)->getChild('main__content'));
    }

    private function event(string $method, ?string $route, ?string $token): ControllerEvent
    {
        $request = Request::create('/api/masilia/menus', $method);
        if ($route !== null) {
            $request->attributes->set('_route', $route);
        }
        if ($token !== null) {
            $request->headers->set('X-CSRF-Token', $token);
        }

        return new ControllerEvent($this->createStub(HttpKernelInterface::class), static fn (): null => null, $request, HttpKernelInterface::MAIN_REQUEST);
    }

    private function subscriber(): CsrfTokenSubscriber
    {
        $tokens = $this->createStub(CsrfTokenManagerInterface::class);
        $tokens->method('isTokenValid')->willReturnCallback(static fn (CsrfToken $token): bool => $token->getId() === 'rest' && $token->getValue() === 'good');

        return new CsrfTokenSubscriber($tokens, 'rest');
    }

    /** @return iterable<string, array{string, ?string, ?string}> */
    public static function refused(): iterable
    {
        yield 'no token' => ['POST', 'masilia.ibexa_menus.api.create', null];
        yield 'wrong token' => ['PUT', 'masilia.ibexa_menus.api.save', 'bad'];
        yield 'delete without token' => ['DELETE', 'masilia.ibexa_menus.api.delete', ''];
    }

    #[DataProvider('refused')]
    public function testAWriteWithoutAValidTokenIsRefusedBeforeTheController(string $method, ?string $route, ?string $token): void
    {
        $event = $this->event($method, $route, $token);

        $this->subscriber()->onController($event);

        $response = ($event->getController())();
        self::assertInstanceOf(JsonResponse::class, $response);
        self::assertSame(403, $response->getStatusCode());
        self::assertStringContainsString('"code":"csrf"', (string) $response->getContent());
    }

    /** @return iterable<string, array{string, ?string, ?string}> */
    public static function allowed(): iterable
    {
        yield 'a valid token' => ['POST', 'masilia.ibexa_menus.api.create', 'good'];
        yield 'a read' => ['GET', 'masilia.ibexa_menus.api.list', null];
        yield 'another route' => ['POST', 'ibexa.content.view', null];
        yield 'no route' => ['POST', null, null];
    }

    #[DataProvider('allowed')]
    public function testTheOtherRequestsGoThrough(string $method, ?string $route, ?string $token): void
    {
        $event = $this->event($method, $route, $token);

        $this->subscriber()->onController($event);

        self::assertNull(($event->getController())());
    }
}
