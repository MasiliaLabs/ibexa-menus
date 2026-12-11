<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Support;

use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Core\MVC\Symfony\SiteAccess;
use Masilia\IbexaMenus\Security\IbexaMenuAccess;
use PHPUnit\Framework\MockObject\Stub;

/** The menu permissions of a user, as the tests need them. */
final class Permissions
{
    /** A user who may do everything with the menus. */
    public static function all(PermissionResolver&Stub $permissions): IbexaMenuAccess
    {
        return self::access($permissions, ['view' => true, 'manage' => true, 'place' => true]);
    }

    /**
     * @param array<string, bool|list<string>> $policies    for each function (view, manage, place): true (unlimited), false (none), or the
     *                                                      siteaccesses that a policy limited by SiteAccess names
     * @param PermissionResolver&Stub          $permissions made by `createStub(PermissionResolver::class)` in the test
     */
    public static function access(PermissionResolver&Stub $permissions, array $policies): IbexaMenuAccess
    {
        $permissions->method('hasAccess')->willReturnCallback(static function (string $module, string $function) use ($policies): bool|array {
            $policy = $policies[$function] ?? false;

            return \is_array($policy) ? [['limitation' => null, 'policies' => []]] : $policy;
        });
        $permissions->method('canUser')->willReturnCallback(static function (string $module, string $function, object $object) use ($policies): bool {
            $policy = $policies[$function] ?? false;

            return $object instanceof SiteAccess && \is_array($policy) && \in_array($object->name, $policy, true);
        });

        return new IbexaMenuAccess($permissions, Installation::scopes());
    }
}
