<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMenus\Security;

use Ibexa\Bundle\Core\DependencyInjection\Security\PolicyProvider\YamlPolicyProvider;

/**
 * Who may see the menus and who may change them, as Ibexa policies of the module "masilia_menu": given by role in the admin.
 *
 * @internal
 */
final class MenusPolicyProvider extends YamlPolicyProvider
{
    /** @return list<string> */
    protected function getFiles(): array
    {
        return [__DIR__.'/../Resources/config/policies.yaml'];
    }
}
