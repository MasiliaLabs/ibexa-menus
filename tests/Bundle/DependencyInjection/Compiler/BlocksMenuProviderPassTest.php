<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Bundle\DependencyInjection\Compiler;

use Masilia\Bundle\IbexaMenus\DependencyInjection\Compiler\BlocksMenuProviderPass;
use Masilia\Bundle\IbexaMenus\DependencyInjection\MasiliaIbexaMenusExtension;
use Masilia\Contracts\IbexaBlocks\CurrentPageMenuProvider;
use Masilia\Contracts\IbexaBlocks\MenuProvider;
use Masilia\IbexaBlocks\Site\NullMenuProvider;
use Masilia\IbexaMenus\Integration\BlocksCurrentPageMenuProvider;
use Masilia\IbexaMenus\Integration\BlocksMenuProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class BlocksMenuProviderPassTest extends TestCase
{
    /** @param array<string, mixed> $config */
    private function container(array $config = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        // What ibexa-blocks does: the contract answers with no menu, until something sets a provider.
        $container->register(NullMenuProvider::class, NullMenuProvider::class);
        $container->setAlias(MenuProvider::class, NullMenuProvider::class);
        (new MasiliaIbexaMenusExtension())->load([$config], $container);

        return $container;
    }

    public function testTheLayoutOfIbexaBlocksGetsTheMenusOfThePackage(): void
    {
        $container = $this->container();

        (new BlocksMenuProviderPass())->process($container);

        // The provider that is told the page is for a layout that tells it: ibexa-blocks 0.15 and later.
        self::assertSame(interface_exists(CurrentPageMenuProvider::class) ? BlocksCurrentPageMenuProvider::class : BlocksMenuProvider::class, (string) $container->getAlias(MenuProvider::class));
    }

    public function testAnOlderLayoutGetsTheProviderThatIsGivenARoot(): void
    {
        $container = new ContainerBuilder();
        $container->register(NullMenuProvider::class, NullMenuProvider::class);
        $container->setAlias(MenuProvider::class, NullMenuProvider::class);
        $container->setParameter('masilia_ibexa_menus.blocks_menu_provider', true);
        $container->register(BlocksMenuProvider::class, BlocksMenuProvider::class);

        (new BlocksMenuProviderPass())->process($container);

        self::assertSame(BlocksMenuProvider::class, (string) $container->getAlias(MenuProvider::class), 'the other provider is not defined: its interface is not there');
    }

    public function testALayoutThatTellsTheProviderThePageGetsTheProviderThatMarksIt(): void
    {
        $container = new ContainerBuilder();
        $container->register(NullMenuProvider::class, NullMenuProvider::class);
        $container->setAlias(MenuProvider::class, NullMenuProvider::class);
        $container->setParameter('masilia_ibexa_menus.blocks_menu_provider', true);
        $container->register(BlocksMenuProvider::class, BlocksMenuProvider::class);
        $container->register(BlocksCurrentPageMenuProvider::class, BlocksCurrentPageMenuProvider::class);

        (new BlocksMenuProviderPass())->process($container);

        self::assertSame(BlocksCurrentPageMenuProvider::class, (string) $container->getAlias(MenuProvider::class));
    }

    public function testTheProjectCanKeepItsOwnProvider(): void
    {
        $container = $this->container(['blocks_menu_provider' => false]);

        (new BlocksMenuProviderPass())->process($container);

        self::assertSame(NullMenuProvider::class, (string) $container->getAlias(MenuProvider::class));
    }
}
