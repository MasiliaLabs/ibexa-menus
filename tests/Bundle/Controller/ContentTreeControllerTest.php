<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Bundle\Controller;

use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Masilia\Bundle\IbexaMenus\Controller\ContentSearchController;
use Masilia\Bundle\IbexaMenus\Controller\ContentTreeController;
use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\IbexaMenus\Api\ContentTreeNode;
use Masilia\IbexaMenus\Api\MenuContents;
use Masilia\IbexaMenus\Tests\Support\FakeContentTree;
use Masilia\IbexaMenus\Tests\Support\MenusFixture;
use Masilia\IbexaMenus\Tests\Support\Permissions;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class ContentTreeControllerTest extends TestCase
{
    private MenuService $service;
    private int $menuId;

    protected function setUp(): void
    {
        $fixture = new MenusFixture();
        $this->service = $fixture->service;
        $this->menuId = $fixture->menu('Main', 'main', 62)['menu'];
    }

    private static function node(int $locationId, int $contentId, bool $container = false, bool $eligible = true, bool $hidden = false): ContentTreeNode
    {
        return new ContentTreeNode($locationId, $contentId, 'Name '.$contentId, $container ? 'folder' : 'page', $container, $eligible, $hidden);
    }

    /**
     * @param list<string>                $granted the functions of masilia_menu that the user has, without limitation
     * @param array<string, list<string>> $limited the functions that the user has for some siteaccesses only
     */
    private function controller(array $granted = ['view'], array $limited = []): ContentTreeController
    {
        $tree = new FakeContentTree([
            62 => [self::node(70, 184), self::node(71, 12, hidden: true), self::node(72, 300, container: true, eligible: false)],
            2 => [self::node(62, 100, container: true, eligible: false)],
        ], forbidden: [900]);
        $inMenu = new class implements MenuContents {
            public function inMenu(int $menuId, array $contentIds): array
            {
                return array_values(array_intersect($contentIds, [184, 300]));
            }
        };

        $controller = new ContentTreeController($tree, $inMenu, $this->service, Permissions::access($this->createStub(PermissionResolver::class), array_fill_keys($granted, true) + $limited));
        $authorization = $this->createStub(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')->willReturnCallback(static fn (mixed $attribute): bool => !$attribute instanceof Attribute || ($attribute->module === 'masilia_menu' && \in_array($attribute->function, $granted, true)));
        $container = new Container();
        $container->set('security.authorization_checker', $authorization);
        $controller->setContainer($container);

        return $controller;
    }

    /** @param array<string, scalar> $query
     * @return array{int, array<string, mixed>} */
    private function get(array $query, ?ContentTreeController $controller = null): array
    {
        $response = ($controller ?? $this->controller())(Request::create('/x', 'GET', $query));
        self::assertInstanceOf(JsonResponse::class, $response);

        return [$response->getStatusCode(), json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR)];
    }

    public function testTheTreeOfAMenuStartsAtItsSiteRootAndMarksThePagesItAlreadyHas(): void
    {
        [$status, $data] = $this->get(['menu_id' => $this->menuId]);

        self::assertSame(200, $status);
        self::assertSame(62, $data['location']['locationId'], 'the root of the site of the menu');
        self::assertSame([70, 71, 72], array_column($data['children'], 'locationId'));
        self::assertSame([true, false, true], array_column($data['children'], 'inMenu'));
        self::assertSame([true, true, false], array_column($data['children'], 'eligible'));
        self::assertSame([false, true, false], array_column($data['children'], 'hidden'));
        self::assertSame(['locationId', 'contentId', 'name', 'contentTypeIdentifier', 'isContainer', 'eligible', 'hidden', 'inMenu'], array_keys($data['children'][0]));
        self::assertFalse($data['hasMore']);
    }

    public function testAUserLimitedToOtherSiteaccessesDoesNotSeeTheTreeOfTheMenu(): void
    {
        // The menu is a menu of before the scopes, for the root 62 (the site "site_group": site, site_fr, site_ar).
        [$status, $data] = $this->get(['menu_id' => $this->menuId], $this->controller([], ['view' => ['mattcch']]));
        self::assertSame([403, 'forbidden'], [$status, $data['error']['code']]);

        [$allowed] = $this->get(['menu_id' => $this->menuId], $this->controller([], ['view' => ['site_ar']]));
        self::assertSame(200, $allowed);
    }

    public function testAnotherLocationCanBeOpenedAndPaged(): void
    {
        [, $data] = $this->get(['menu_id' => $this->menuId, 'location_id' => 62, 'offset' => 1, 'limit' => 1]);

        self::assertSame([71], array_column($data['children'], 'locationId'));
        self::assertSame([3, 1, 2, true], [$data['total'], $data['offset'], $data['nextOffset'], $data['hasMore']]);
    }

    public function testWithoutAMenuTheTreeStartsAtTheRootOfTheContentAndNothingIsMarked(): void
    {
        [, $data] = $this->get([]);

        self::assertSame(2, $data['location']['locationId']);
        self::assertSame([62], array_column($data['children'], 'locationId'));
        self::assertSame([false], array_column($data['children'], 'inMenu'));
    }

    public function testTheLimitIsKeptBetween1AndTheMaximum(): void
    {
        [, $huge] = $this->get(['location_id' => 62, 'limit' => 100000]);
        [, $none] = $this->get(['location_id' => 62, 'limit' => 0]);

        self::assertCount(3, $huge['children']);
        self::assertCount(1, $none['children'], 'a limit under 1 is 1');
    }

    public function testAnUnknownMenuOrLocationIsNotFoundAndAnUnreadableOneIsForbidden(): void
    {
        self::assertSame(404, $this->get(['menu_id' => 9999])[0]);
        self::assertSame(404, $this->get(['location_id' => 12345])[0]);
        [$status, $data] = $this->get(['location_id' => 900]);

        self::assertSame(403, $status);
        self::assertSame('forbidden', $data['error']['code']);
    }

    public function testItNeedsThePolicyToSeeTheMenus(): void
    {
        $this->expectException(AccessDeniedException::class);

        $this->controller([])->performAccessCheck();
    }

    public function testViewIsEnoughBecauseNothingIsChanged(): void
    {
        $this->controller(['view'])->performAccessCheck();

        self::assertTrue(true);
    }

    private function search(array $query, ?ContentTreeController $controller = null): array
    {
        $tree = new FakeContentTree([
            62 => [self::node(70, 184), self::node(71, 12, hidden: true), self::node(72, 300, container: true, eligible: false)],
            2 => [self::node(62, 100, container: true, eligible: false)],
        ]);
        $inMenu = new class implements MenuContents {
            public function inMenu(int $menuId, array $contentIds): array
            {
                return array_values(array_intersect($contentIds, [184]));
            }
        };
        $search = new ContentSearchController($tree, $inMenu, $this->service, Permissions::access($this->createStub(PermissionResolver::class), ['view' => true]));
        $authorization = $this->createStub(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')->willReturn(true);
        $container = new Container();
        $container->set('security.authorization_checker', $authorization);
        $search->setContainer($container);
        $response = $search(Request::create('/x', 'GET', $query));
        self::assertInstanceOf(JsonResponse::class, $response);

        return [$response->getStatusCode(), json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR)];
    }

    public function testTheSearchFindsThePagesThatCanGoInTheMenuAndMarksTheOnesItHas(): void
    {
        [$status, $data] = $this->search(['menu_id' => $this->menuId, 'q' => 'name 1']);

        self::assertSame(200, $status);
        self::assertSame([184, 12], array_column($data['results'], 'contentId'), 'the container that cannot go in a menu is not offered');
        self::assertSame([true, false], array_column($data['results'], 'inMenu'));
        self::assertTrue($data['results'][1]['hidden']);
    }

    public function testATextOfOneCharacterFindsNothingAndAMenuThatDoesNotExistIsNotFound(): void
    {
        self::assertSame([200, ['results' => []]], $this->search(['menu_id' => $this->menuId, 'q' => 'a']));
        self::assertSame(404, $this->search(['menu_id' => 9999, 'q' => 'about'])[0]);
    }
}
