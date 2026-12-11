<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Security;

use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Core\MVC\Symfony\SiteAccess;
use Masilia\Contracts\IbexaMenus\Value\Menu;
use Masilia\IbexaMenus\Scope\Scopes;

/**
 * {@see MenuAccess} on the permissions of Ibexa.
 *
 * @internal
 */
final readonly class IbexaMenuAccess implements MenuAccess
{
    private const string MODULE = 'masilia_menu';

    public function __construct(
        private PermissionResolver $permissions,
        private Scopes $scopes,
    ) {
    }

    public function canView(Menu $menu): bool
    {
        return $this->allows('view', $menu->scope, $menu->rootLocationId);
    }

    public function canManage(Menu $menu): bool
    {
        return $this->allows('manage', $menu->scope, $menu->rootLocationId);
    }

    public function canPlace(Menu $menu): bool
    {
        return $this->allows('place', $menu->scope, $menu->rootLocationId) || $this->canManage($menu);
    }

    public function canCreate(?string $scope): bool
    {
        // A menu that is made is given its scope: its root follows from it.
        return $this->allows('manage', $scope, null);
    }

    public function mayView(): bool
    {
        return $this->permissions->hasAccess(self::MODULE, 'view') !== false;
    }

    public function mayManage(): bool
    {
        return $this->permissions->hasAccess(self::MODULE, 'manage') !== false;
    }

    private function allows(string $function, ?string $scope, ?int $root): bool
    {
        $access = $this->permissions->hasAccess(self::MODULE, $function);
        if (\is_bool($access)) {
            return $access;
        }

        // Limited: by siteaccess.
        $reached = $this->reached($scope, $root);
        if ($reached === null) {
            return false;
        }
        [$siteAccesses, $all] = $reached;
        if ($siteAccesses === []) {
            return false;
        }

        $allowed = array_map(fn (string $name): bool => $this->permissions->canUser(self::MODULE, $function, new SiteAccess($name)), $siteAccesses);

        return $all ? !\in_array(false, $allowed, true) : \in_array(true, $allowed, true);
    }

    /**
     * The siteaccesses a menu shows on, and whether the user needs all of them (else one is enough); null when they cannot be told.
     *
     * @return array{list<string>, bool}|null
     */
    private function reached(?string $scope, ?int $root): ?array
    {
        if ($scope === null && $root === null) {
            return [$this->scopes->frontSiteaccesses(), true];
        }
        if ($scope !== null) {
            $siteAccesses = $this->scopes->siteaccessesOf($scope);

            return [$siteAccesses, \in_array($scope, $this->scopes->frontSiteaccesses(), true)];
        }

        // A menu of before the scopes: the siteaccesses of the sites that have its root.
        $siteAccesses = [];
        foreach ($this->scopes->sitesOfRoot($root) as $site) {
            array_push($siteAccesses, ...$this->scopes->siteaccessesOf($site));
        }
        $siteAccesses = array_values(array_unique($siteAccesses));

        return $siteAccesses === [] ? null : [$siteAccesses, false];
    }
}
