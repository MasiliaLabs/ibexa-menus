<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMenus;

use Masilia\Bundle\IbexaMenus\DependencyInjection\Compiler\BlocksMenuProviderPass;
use Masilia\Bundle\IbexaMenus\Security\MenusPolicyProvider;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/** The menus of a site: the registry in the database, the admin that edits it, and what renders it on the front. */
final class MasiliaIbexaMenusBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        // The "masilia_menu" permissions: who may see the menus, who may change them.
        /** @var \Ibexa\Bundle\Core\DependencyInjection\IbexaCoreExtension $core */
        $core = $container->getExtension('ibexa');
        $core->addPolicyProvider(new MenusPolicyProvider());

        $container->addCompilerPass(new BlocksMenuProviderPass());
    }
}
