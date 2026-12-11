<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Bundle\Controller;

use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Masilia\Bundle\IbexaMenus\Controller\MenusController;
use Masilia\Contracts\IbexaMenus\Value\MenuDraft;
use Masilia\IbexaMenus\Persistence\DoctrineMenuService;
use Masilia\IbexaMenus\Tests\Support\FixedLanguages;
use Masilia\IbexaMenus\Tests\Support\InMemoryMenuRepository;
use Masilia\IbexaMenus\Tests\Support\Installation;
use Masilia\IbexaMenus\Tests\Support\RecordingInvalidator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Twig\Environment;

final class MenusControllerTest extends TestCase
{
    private DoctrineMenuService $service;

    /** @var list<array{string, array<string, mixed>}> */
    private array $rendered = [];

    protected function setUp(): void
    {
        $this->service = new DoctrineMenuService(new InMemoryMenuRepository(), new FixedLanguages(), new RecordingInvalidator(new InMemoryMenuRepository()), Installation::scopes());
        $this->rendered = [];
    }

    private function controller(bool $mayView = true): MenusController
    {
        $twig = $this->createStub(Environment::class);
        $twig->method('render')->willReturnCallback(function (string $template, array $context): string {
            $this->rendered[] = [$template, $context];

            return '<page>';
        });
        $authorization = $this->createStub(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')->willReturnCallback(static fn (mixed $attribute): bool => !$attribute instanceof Attribute || ($mayView && $attribute->module === 'masilia_menu' && $attribute->function === 'view'));
        $container = new Container();
        $container->set('twig', $twig);
        $container->set('security.authorization_checker', $authorization);
        $controller = new MenusController($this->service);
        $controller->setContainer($container);

        return $controller;
    }

    public function testTheListIsTheShellOfTheApplication(): void
    {
        $response = $this->controller()->list();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([['@ibexadesign/menus/page.html.twig', ['menu' => null]]], $this->rendered);
    }

    public function testTheEditorOfAMenuGetsTheMenuForTheTitleAndTheBreadcrumbs(): void
    {
        $menu = $this->service->createMenu(new MenuDraft('Main', 'main', 62));

        $this->controller()->edit($menu->id);

        self::assertCount(1, $this->rendered);
        self::assertSame($menu->id, $this->rendered[0][1]['menu']->id);
    }

    public function testAMenuThatDoesNotExistIs404(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controller()->edit(404);
    }

    public function testThePagesNeedThePolicyToSeeTheMenus(): void
    {
        $this->expectException(AccessDeniedException::class);

        $this->controller(false)->performAccessCheck();
    }
}
