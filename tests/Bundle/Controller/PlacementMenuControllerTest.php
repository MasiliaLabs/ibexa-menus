<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Bundle\Controller;

use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Masilia\Bundle\IbexaMenus\Controller\PlacementMenuController;
use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\IbexaMenus\Api\ContentSummary;
use Masilia\IbexaMenus\FieldType\MenuItem\Form\PlacementOptions;
use Masilia\IbexaMenus\Placement\ItemLabels;
use Masilia\IbexaMenus\Tests\Support\FakeContentSummaries;
use Masilia\IbexaMenus\Tests\Support\FixedAffectedMenus;
use Masilia\IbexaMenus\Tests\Support\MenusFixture;
use Masilia\IbexaMenus\Tests\Support\Permissions;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class PlacementMenuControllerTest extends TestCase
{
    private MenuService $service;
    private int $menuId;

    protected function setUp(): void
    {
        $fixture = new MenusFixture();
        $this->service = $fixture->service;
        $this->menuId = $fixture->menu('Main', 'main', 62)['menu'];
    }

    /**
     * @param list<string>                $granted the functions of masilia_menu that the user has, without limitation
     * @param array<string, list<string>> $limited the functions that the user has for some siteaccesses only
     */
    private function controller(array $granted = ['place'], array $limited = []): PlacementMenuController
    {
        $summaries = new FakeContentSummaries([184 => new ContentSummary(184, 'About us', 1840, true, false), 12 => new ContentSummary(12, 'Our team', 120, true, false)]);
        $access = Permissions::access($this->createStub(PermissionResolver::class), array_fill_keys($granted, true) + $limited);
        $controller = new PlacementMenuController($this->service, new PlacementOptions($this->service, new FixedAffectedMenus(), new ItemLabels($summaries), $access), $access);

        $authorization = $this->createStub(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')->willReturnCallback(static fn (mixed $attribute): bool => !$attribute instanceof Attribute || ($attribute->module === 'masilia_menu' && (\in_array($attribute->function, $granted, true) || isset($limited[$attribute->function]))));
        $container = new Container();
        $container->set('security.authorization_checker', $authorization);
        $controller->setContainer($container);

        return $controller;
    }

    /**
     * @param array<string, scalar> $query
     *
     * @return array{int, array<string, mixed>}
     */
    private function get(int $id, array $query = [], ?PlacementMenuController $controller = null): array
    {
        $response = ($controller ?? $this->controller())(Request::create('/x', 'GET', $query), $id);
        self::assertInstanceOf(JsonResponse::class, $response);

        return [$response->getStatusCode(), json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR)];
    }

    public function testTheItemsOfAMenuComeWithTheDefaultParentsOfThePage(): void
    {
        [$status, $data] = $this->get($this->menuId, ['language' => 'eng-GB', 'parents' => '184,x,184,777']);

        self::assertSame(200, $status);
        self::assertTrue($data['loaded']);
        self::assertSame(['Home', 'About us', 'Tools'], array_column($data['items'], 'label'));
        self::assertCount(1, $data['defaultParents'], 'only the page 184 is in the menu; a repeated or wrong id is ignored');
    }

    public function testAMenuThatDoesNotExistIs404AndOneOfAnotherSiteIs403(): void
    {
        self::assertSame(404, $this->get(9999)[0]);

        $user = $this->controller([], ['place' => ['mattcch']]);
        [$status, $data] = $this->get($this->menuId, [], $user);
        self::assertSame([403, 'forbidden'], [$status, $data['error']['code']]);

        self::assertSame(200, $this->get($this->menuId, [], $this->controller([], ['place' => ['site_ar']]))[0]);
    }

    public function testAnyRightOnTheMenusOpensTheRouteAndNoRightDoesNot(): void
    {
        foreach (['place', 'manage', 'view'] as $function) {
            $this->controller([$function])->performAccessCheck();
        }
        $this->controller([], ['place' => ['site']])->performAccessCheck();

        $this->expectException(AccessDeniedException::class);
        $this->controller([])->performAccessCheck();
    }
}
