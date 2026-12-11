<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Security;

use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Masilia\Contracts\IbexaMenus\Value\Menu;
use Masilia\IbexaMenus\Security\IbexaMenuAccess;
use Masilia\IbexaMenus\Tests\Support\Permissions;
use PHPUnit\Framework\TestCase;

/**
 * The policies of the menus with the SiteAccess limitation: who reaches which menu.
 */
final class IbexaMenuAccessTest extends TestCase
{
    /**
     * @param array<string, bool|list<string>> $policies for each function: true (unlimited), false (none), or the siteaccesses that a limited policy names
     */
    private function access(array $policies): IbexaMenuAccess
    {
        return Permissions::access($this->createStub(PermissionResolver::class), $policies);
    }

    private function menu(?string $scope, ?int $root = null): Menu
    {
        return new Menu(1, 'r', 'Menu', 'main', $root, 0, $scope);
    }

    public function testAnUnlimitedPolicyReachesEveryMenuAndNoPolicyNone(): void
    {
        $all = $this->access(['view' => true, 'manage' => true, 'place' => true]);
        $none = $this->access([]);

        foreach ([$this->menu(null), $this->menu('site_group', 62), $this->menu('site_ar', 62), $this->menu(null, 62)] as $menu) {
            self::assertSame([true, true, true], [$all->canView($menu), $all->canManage($menu), $all->canPlace($menu)]);
            self::assertSame([false, false, false], [$none->canView($menu), $none->canManage($menu), $none->canPlace($menu)]);
        }
        self::assertTrue($all->canCreate('site_ar'));
        self::assertTrue($all->canCreate(null));
        self::assertFalse($none->canCreate('site_ar'));
        self::assertSame([true, true, false, false], [$all->mayView(), $all->mayManage(), $none->mayView(), $none->mayManage()]);
    }

    public function testALimitedPolicyReachesTheMenusOfItsSiteaccessesOnly(): void
    {
        $access = $this->access(['view' => ['site', 'site_fr'], 'manage' => ['site_fr']]);

        self::assertTrue($access->canView($this->menu('site_group', 62)), 'a site: one of its siteaccesses is enough');
        self::assertTrue($access->canView($this->menu('site_fr', 62)));
        self::assertFalse($access->canView($this->menu('site_ar', 62)), 'a menu for a siteaccess needs that one');
        self::assertFalse($access->canView($this->menu('mattcch_group', 795)), 'another site');
        self::assertTrue($access->canManage($this->menu('site_group', 62)));
        self::assertFalse($access->canManage($this->menu('site', 62)));
        self::assertTrue($access->canCreate('site_fr'));
        self::assertFalse($access->canCreate('africa_group'));
    }

    public function testAMenuForEverySiteNeedsEveryFrontSiteaccess(): void
    {
        $one = $this->access(['view' => ['site', 'site_fr', 'site_ar'], 'manage' => ['site', 'site_fr', 'site_ar']]);
        $every = $this->access(['view' => ['site', 'site_fr', 'site_ar', 'mattcch', 'africa_integrates']]);

        self::assertFalse($one->canView($this->menu(null)), 'a user who has one site does not change what all the sites show');
        self::assertFalse($one->canCreate(null));
        self::assertTrue($every->canView($this->menu(null)));
    }

    public function testAMenuOfBeforeTheScopesIsCheckedThroughTheSiteaccessesThatHaveItsRoot(): void
    {
        $access = $this->access(['view' => ['site_ar']]);

        self::assertTrue($access->canView($this->menu(null, 62)));
        self::assertFalse($access->canView($this->menu(null, 795)));
        self::assertFalse($access->canView($this->menu(null, 999)), 'no site has this root: only an unlimited policy reaches it');
    }

    public function testManageIncludesPlaceAndPlaceDoesNotIncludeManage(): void
    {
        $manager = $this->access(['manage' => ['site']]);
        $placer = $this->access(['place' => ['site']]);

        self::assertTrue($manager->canPlace($this->menu('site', 62)));
        self::assertFalse($manager->canPlace($this->menu('site_fr', 62)));
        self::assertTrue($placer->canPlace($this->menu('site', 62)));
        self::assertFalse($placer->canManage($this->menu('site', 62)));
        self::assertFalse($placer->canView($this->menu('site', 62)), 'placing a page does not give the right to read the menus');
    }
}
