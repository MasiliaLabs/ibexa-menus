<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Bundle\DependencyInjection;

use Masilia\Bundle\IbexaMenus\DependencyInjection\MasiliaIbexaMenusExtension;
use Masilia\Bundle\IbexaMenus\EventListener\RepositoryMenuCacheSubscriber;
use Masilia\Contracts\IbexaMenus\MenuResolver;
use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\IbexaMenus\Cache\IbexaMenuCacheInvalidator;
use Masilia\IbexaMenus\Cache\MenuCache;
use Masilia\IbexaMenus\Cache\MenuCacheInvalidator;
use Masilia\IbexaMenus\FieldType\MenuItem\LegacyConverter;
use Masilia\IbexaMenus\FieldType\MenuItem\MenuItemStorage;
use Masilia\IbexaMenus\FieldType\MenuItem\SearchField;
use Masilia\IbexaMenus\FieldType\MenuItem\Type;
use Masilia\IbexaMenus\HttpCache\PurgingMenuCacheInvalidator;
use Masilia\IbexaMenus\HttpCache\TaggingMenuResolver;
use Masilia\IbexaMenus\Persistence\DoctrineMenuService;
use Masilia\IbexaMenus\Persistence\MenuRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Yaml\Yaml;

final class MasiliaIbexaMenusExtensionTest extends TestCase
{
    public function testPrependsMappingsMigrationsAndTranslations(): void
    {
        $container = new ContainerBuilder();
        (new MasiliaIbexaMenusExtension())->prepend($container);

        $orm = $container->getExtensionConfig('doctrine')[0]['orm']['mappings']['MasiliaIbexaMenus'];
        self::assertSame('attribute', $orm['type']);
        self::assertFalse($orm['is_bundle']);
        self::assertSame('Masilia\IbexaMenus\Persistence\Entity', $orm['prefix']);
        self::assertStringEndsWith('/src/bundle/DependencyInjection/../../lib/Persistence/Entity', $orm['dir'], 'The entities sit in src/lib.');

        $paths = $container->getExtensionConfig('doctrine_migrations')[0]['migrations_paths'];
        self::assertArrayHasKey('Masilia\\Bundle\\IbexaMenus\\Migrations', $paths);

        self::assertSame(['masilia_ibexa_menus'], $container->getExtensionConfig('bazinga_js_translation')[0]['active_domains']);
    }

    public function testTheSettingsOfASiteBecomeParametersOfItsScope(): void
    {
        $container = new ContainerBuilder();
        (new MasiliaIbexaMenusExtension())->load([['system' => ['site' => ['menu_types' => ['main' => 'menu.type.main'], 'cache_ttl' => 60]]]], $container);

        self::assertSame(['main' => 'menu.type.main'], $container->getParameter('masilia_ibexa_menus.site.menu_types'));
        self::assertSame(60, $container->getParameter('masilia_ibexa_menus.site.cache_ttl'));
    }

    public function testTheDefaultScopeHasNoTypeAndADayOfCache(): void
    {
        $container = new ContainerBuilder();
        (new MasiliaIbexaMenusExtension())->load([], $container);

        self::assertSame([], $container->getParameter('masilia_ibexa_menus.default.menu_types'));
        self::assertSame(86400, $container->getParameter('masilia_ibexa_menus.default.cache_ttl'));
        self::assertSame(20, $container->getParameter('masilia_ibexa_menus.default.history_size'), 'twenty revisions of a menu are kept unless a site says otherwise');
        self::assertSame(['hidden_content_types' => []], $container->getParameter('masilia_ibexa_menus.default.content_tree'), 'the content tree leaves nothing out unless a site says so');
    }

    public function testTheMenusOfBlocksComeFromThePackageUnlessTheProjectSaysNo(): void
    {
        $container = new ContainerBuilder();
        $extension = new MasiliaIbexaMenusExtension();
        $extension->load([], $container);
        self::assertTrue($container->getParameter('masilia_ibexa_menus.blocks_menu_provider'));

        $off = new ContainerBuilder();
        $extension->load([['blocks_menu_provider' => false]], $off);
        self::assertFalse($off->getParameter('masilia_ibexa_menus.blocks_menu_provider'));
    }

    public function testTheMenuServiceAndWhatItNeedsAreWired(): void
    {
        $container = new ContainerBuilder();
        (new MasiliaIbexaMenusExtension())->load([], $container);

        self::assertSame(DoctrineMenuService::class, (string) $container->getAlias(MenuService::class));
        self::assertTrue($container->hasAlias(MenuRepository::class));
        self::assertTrue($container->hasDefinition(IbexaMenuCacheInvalidator::class));
        self::assertTrue($container->hasDefinition(MenuCache::class), 'The resolver with the cache is what the HTTP cache tagging wraps.');
    }

    public function testThePagesAreTaggedAndPurgedWhenTheHttpCacheIsInstalled(): void
    {
        $container = new ContainerBuilder();
        (new MasiliaIbexaMenusExtension())->load([], $container);

        // ibexa/http-cache and FOS HttpCache are dev dependencies of the package: they are here.
        self::assertSame(TaggingMenuResolver::class, (string) $container->getAlias(MenuResolver::class));
        self::assertSame(PurgingMenuCacheInvalidator::class, (string) $container->getAlias(MenuCacheInvalidator::class));
        self::assertTrue($container->hasDefinition(RepositoryMenuCacheSubscriber::class));
        self::assertTrue($container->getDefinition(RepositoryMenuCacheSubscriber::class)->isAutoconfigured());
    }

    public function testTheUniversalDiscoveryWidgetOffersAnyContent(): void
    {
        $container = new ContainerBuilder();
        (new MasiliaIbexaMenusExtension())->prepend($container);

        $widget = $this->ibexaConfig($container)['system']['default']['universal_discovery_widget_module']['configuration'];
        self::assertFalse($widget['masilia_menu_content']['containers_only']);
        self::assertArrayNotHasKey('masilia_menu_root', $widget, 'a menu is for a site, no longer for a location: nothing picks a root');
        self::assertFalse($widget['masilia_menu_content']['multiple']);
    }

    /** @return array<string, mixed> every `ibexa` config that the bundle prepended, merged */
    private function ibexaConfig(ContainerBuilder $container): array
    {
        return array_merge_recursive(...$container->getExtensionConfig('ibexa'));
    }

    public function testTheFieldMenuitemHasItsFormItsViewAndItsSettingsTemplatesInTheAdmin(): void
    {
        $container = new ContainerBuilder();
        (new MasiliaIbexaMenusExtension())->prepend($container);

        $system = $this->ibexaConfig($container)['system'];
        self::assertSame('@ibexadesign/menuitem/edit.html.twig', $system['admin_group']['admin_ui_forms']['content_edit']['form_templates'][0]['template']);
        self::assertSame('@ibexadesign/menuitem/view.html.twig', $system['admin_group']['field_templates'][0]['template']);
        self::assertGreaterThan(0, $system['admin_group']['field_templates'][0]['priority'], 'above the front office');
        self::assertSame('@ibexadesign/menuitem/definition_settings.html.twig', $system['default']['fielddefinition_settings_templates'][0]['template']);
        self::assertSame('@ibexadesign/menuitem/definition_edit.html.twig', $system['default']['fielddefinition_edit_templates'][0]['template']);
        foreach (['edit', 'view', 'definition_settings', 'definition_edit'] as $name) {
            self::assertFileExists(__DIR__.'/../../../src/bundle/Resources/views/themes/admin/menuitem/'.$name.'.html.twig');
        }
    }

    public function testTheFieldTypeMenuitemIsRegisteredWithItsStorageConverterAndIndexer(): void
    {
        $container = new ContainerBuilder();
        (new MasiliaIbexaMenusExtension())->load([], $container);

        $tags = [
            Type::class => 'ibexa.field_type',
            MenuItemStorage::class => 'ibexa.field_type.storage.external.handler',
            LegacyConverter::class => 'ibexa.field_type.storage.legacy.converter',
            SearchField::class => 'ibexa.field_type.indexable',
        ];
        foreach ($tags as $service => $tag) {
            $definition = $container->getDefinition($service);
            self::assertSame([['alias' => 'menuitem']], $definition->getTag($tag), $service);
        }
        self::assertTrue($container->getDefinition(Type::class)->isAutowired(), 'A service with a parent does not get the defaults.');
    }

    public function testThePoliciesOfTheModuleAreViewManageAndPlaceAndEachCanBeLimitedToSiteaccesses(): void
    {
        $policies = Yaml::parseFile(__DIR__.'/../../../src/bundle/Resources/config/policies.yaml');

        self::assertSame(['masilia_menu' => ['view' => ['SiteAccess'], 'manage' => ['SiteAccess'], 'place' => ['SiteAccess']]], $policies);
    }
}
