<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Resolver;

use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\Contracts\IbexaMenus\Value\Menu;
use Masilia\Contracts\IbexaMenus\Value\MenuTree;
use Masilia\IbexaMenus\Resolver\ContentLinkResolver;
use Masilia\IbexaMenus\Resolver\DefaultMenuResolver;
use Masilia\IbexaMenus\Resolver\ResolverContext;
use Masilia\IbexaMenus\Tests\Support\Installation;
use PHPUnit\Framework\TestCase;

/**
 * Which menu a siteaccess gets: the most specific one that there is.
 */
final class ScopeResolutionTest extends TestCase
{
    /**
     * @param array<string, int> $forScope menu ids by "type:scope" ("main:" is the menu of every site)
     * @param array<string, int> $forRoot  menu ids by "type:root" (the menus that only know a root)
     */
    private function resolver(string $siteAccess, array $forScope, array $forRoot = [], int $root = 62): DefaultMenuResolver
    {
        $menu = static fn (int $id, ?string $scope, ?int $root): Menu => new Menu($id, 'r'.$id, 'Menu '.$id, 'main', $root, 0, $scope);

        $menus = $this->createStub(MenuService::class);
        $menus->method('findMenuForScope')->willReturnCallback(static function (string $type, ?string $scope) use ($forScope, $menu): ?Menu {
            $id = $forScope[$type.':'.($scope ?? '')] ?? null;

            return $id === null ? null : $menu($id, $scope, null);
        });
        $menus->method('findMenu')->willReturnCallback(static function (string $type, int $root) use ($forRoot, $menu): ?Menu {
            $id = $forRoot[$type.':'.$root] ?? null;

            return $id === null ? null : $menu($id, null, $root);
        });
        $menus->method('loadTree')->willReturnCallback(static fn (int $id): MenuTree => new MenuTree($menu($id, null, null), 'v', []));

        $links = new class implements ContentLinkResolver {
            public function find(array $contentIds, array $languages, ?string $siteAccess): array
            {
                return [];
            }
        };
        $context = new readonly class($siteAccess, $root) implements ResolverContext {
            public function __construct(private string $siteAccess, private int $root)
            {
            }

            public function languages(): array
            {
                return ['eng-GB'];
            }

            public function siteAccess(): ?string
            {
                return $this->siteAccess;
            }

            public function rootLocationId(): ?int
            {
                return $this->root;
            }

            public function userId(): ?int
            {
                return null;
            }

            public function cacheTtl(): int
            {
                return 60;
            }
        };

        return new DefaultMenuResolver($menus, $links, $context, Installation::scopes());
    }

    public function testAMenuOfTheSiteaccessWinsOverTheOneOfItsSite(): void
    {
        $resolver = $this->resolver('site_ar', ['main:site_ar' => 1, 'main:site_group' => 2, 'main:' => 3]);

        self::assertSame(1, $resolver->resolveCurrent('main')?->menuId);
    }

    public function testWithoutOneForTheSiteaccessTheSiteMenuIsTaken(): void
    {
        $resolver = $this->resolver('site_fr', ['main:site_ar' => 1, 'main:site_group' => 2, 'main:' => 3]);

        self::assertSame(2, $resolver->resolveCurrent('main')?->menuId, 'The menu of the Arabic siteaccess is not the French one.');
    }

    public function testAMenuThatOnlyKnowsTheRootComesAfterTheSitesAndBeforeEverySite(): void
    {
        $legacy = $this->resolver('site', ['main:' => 3], ['main:62' => 4]);
        $site = $this->resolver('site', ['main:site_group' => 2, 'main:' => 3], ['main:62' => 4]);

        self::assertSame(4, $legacy->resolveCurrent('main')?->menuId);
        self::assertSame(2, $site->resolveCurrent('main')?->menuId);
    }

    public function testTheMenuOfEverySiteIsTheLast(): void
    {
        self::assertSame(3, $this->resolver('mattcch', ['main:' => 3])->resolveCurrent('main')?->menuId);
        self::assertNull($this->resolver('mattcch', ['menu_footer:' => 3])->resolveCurrent('main'));
    }

    public function testAnotherSiteHasItsOwnMenuNotTheOneOfTheSiteaccess(): void
    {
        // Asked by root: the site of root 62 is the current one, the site of root 795 is another.
        $resolver = $this->resolver('site_fr', ['main:site_fr' => 1, 'main:' => 3], ['main:795' => 5]);

        self::assertSame(1, $resolver->resolve('main', 62)?->menuId, 'The root of the current siteaccess: the menu of the siteaccess.');
        self::assertSame(5, $resolver->resolve('main', 795)?->menuId, 'The site of that root.');
        self::assertSame(3, $resolver->resolve('main', 313)?->menuId, 'A site that has none takes the menu of every site.');
    }

    public function testASiteaccessThatShowsNoSiteGetsOnlyTheMenusOfTheRootAndOfEverySite(): void
    {
        // An admin siteaccess is in no site: there is no chain, and its root (2) is no site's.
        $resolver = $this->resolver('admin', ['main:site_group' => 2, 'main:' => 3], [], 2);

        self::assertSame(3, $resolver->resolveCurrent('main')?->menuId);
    }
}
