<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMenus\DependencyInjection;

use FOS\HttpCache\ResponseTagger;
use Ibexa\Bundle\Core\DependencyInjection\Configuration\SiteAccessAware\ConfigurationProcessor;
use Ibexa\Contracts\HttpCache\PurgeClient\PurgeClientInterface;
use Kaliop\IbexaMigrationBundle\Core\Executor\RepositoryExecutor;
use Masilia\Contracts\IbexaAi\Os\Capability;
use Masilia\Contracts\IbexaBlocks\CurrentPageMenuProvider;
use Masilia\Contracts\IbexaBlocks\MenuProvider;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

/** @internal */
final class MasiliaIbexaMenusExtension extends Extension implements PrependExtensionInterface
{
    public function getAlias(): string
    {
        return 'masilia_ibexa_menus';
    }

    public function prepend(ContainerBuilder $container): void
    {
        $container->prependExtensionConfig('doctrine', [
            'orm' => [
                'mappings' => [
                    'MasiliaIbexaMenus' => [
                        'type' => 'attribute',
                        'is_bundle' => false,
                        'dir' => __DIR__.'/../../lib/Persistence/Entity',
                        'prefix' => 'Masilia\IbexaMenus\Persistence\Entity',
                        'alias' => 'MasiliaIbexaMenus',
                    ],
                ],
            ],
        ]);
        // The texts of the admin pages (React) come from the translation domain of this bundle, published to the scripts of the admin.
        $container->prependExtensionConfig('bazinga_js_translation', ['active_domains' => ['masilia_ibexa_menus']]);
        // What the Universal Discovery Widget offers on the menus page: any content for an item, and a container for the root of a menu.
        $container->prependExtensionConfig('ibexa', [
            'system' => ['default' => ['universal_discovery_widget_module' => ['configuration' => [
                'masilia_menu_content' => ['multiple' => false, 'containers_only' => false, 'allow_confirmation' => true, 'allow_redirects' => false],
            ]]]],
        ]);
        // The field menuitem in the admin: its form (the widget of the menus), its view, and its (empty) settings.
        $container->prependExtensionConfig('ibexa', [
            'system' => [
                'default' => [
                    'fielddefinition_settings_templates' => [['template' => '@ibexadesign/menuitem/definition_settings.html.twig']],
                    'fielddefinition_edit_templates' => [['template' => '@ibexadesign/menuitem/definition_edit.html.twig']],
                ],
                'admin_group' => [
                    'field_templates' => [['template' => '@ibexadesign/menuitem/view.html.twig', 'priority' => 30]],
                    'admin_ui_forms' => ['content_edit' => ['form_templates' => [['template' => '@ibexadesign/menuitem/edit.html.twig', 'priority' => 1]]]],
                ],
            ],
        ]);
        $container->prependExtensionConfig('doctrine_migrations', [
            'migrations_paths' => [
                'Masilia\\Bundle\\IbexaMenus\\Migrations' => __DIR__.'/../Migrations',
            ],
        ]);
    }

    public function load(array $configs, ContainerBuilder $container): void
    {
        $config = $this->processConfiguration(new Configuration(), $configs);

        $loader = new YamlFileLoader($container, new FileLocator(__DIR__.'/../Resources/config'));
        $loader->load('default_settings.yaml');
        $loader->load('services.yaml');
        $loader->load('field_type.yaml');
        if (interface_exists(MenuProvider::class)) {
            $loader->load('blocks.yaml');
            if (interface_exists(CurrentPageMenuProvider::class)) {
                $loader->load('blocks_current_page.yaml');
            }
        }
        // The capabilities of the assistant only when masilia/ibexa-ai is there to run them.
        if (interface_exists(Capability::class)) {
            $loader->load('capabilities.yaml');
        }
        // The step `menu` of the Kaliop migrations only when that bundle is there.
        if (class_exists(RepositoryExecutor::class)) {
            $loader->load('kaliop.yaml');
        }
        if (interface_exists(PurgeClientInterface::class) && class_exists(ResponseTagger::class)) {
            $loader->load('http_cache.yaml');
        }

        // The settings that change from one site to the next: read with the ConfigResolver, in the "masilia_ibexa_menus" namespace.
        $processor = new ConfigurationProcessor($container, 'masilia_ibexa_menus');
        $processor->mapSetting('menu_types', $config);
        $processor->mapSetting('cache_ttl', $config);
        $processor->mapSetting('history_size', $config);
        $processor->mapSetting('content_tree', $config);

        $container->setParameter('masilia_ibexa_menus.blocks_menu_provider', $config['blocks_menu_provider']);
    }
}
