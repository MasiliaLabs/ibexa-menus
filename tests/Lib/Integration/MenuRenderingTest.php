<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Integration;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Knp\Menu\ItemInterface;
use Knp\Menu\MenuFactory;
use Masilia\Contracts\IbexaMenus\MenuResolver;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\ResolvedItem;
use Masilia\Contracts\IbexaMenus\Value\ResolvedMenu;
use Masilia\IbexaMenus\Integration\BlocksMenuProvider;
use Masilia\IbexaMenus\Knp\KnpMenuFactory;
use Masilia\IbexaMenus\Twig\MenuExtension;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class MenuRenderingTest extends TestCase
{
    /** @var list<string> */
    private array $asked = [];

    private function resolver(): MenuResolver
    {
        $resolver = $this->createStub(MenuResolver::class);
        $resolver->method('resolve')->willReturnCallback(function (string $type, int $root): ?ResolvedMenu {
            $this->asked[] = $type.':'.$root;

            return $type === 'main' ? new ResolvedMenu(7, 'Main', [new ResolvedItem(1, ItemKind::Link, 'Docs', 'Docs', 'https://docs.test', '_blank', [])]) : null;
        });

        return $resolver;
    }

    public function testTheLayoutOfIbexaBlocksGetsAKnpMenuOrNull(): void
    {
        $provider = new BlocksMenuProvider($this->resolver(), new KnpMenuFactory(new MenuFactory()));

        $menu = $provider->menu('main', 62);

        self::assertInstanceOf(ItemInterface::class, $menu);
        self::assertSame('Main', $menu->getName());
        self::assertSame(['main:62'], $this->asked);
        self::assertNull($provider->menu('menu_footer', 62));
    }

    public function testATemplateAsksForAMenuOfTheSiteOrOfARoot(): void
    {
        $config = $this->createStub(ConfigResolverInterface::class);
        $config->method('getParameter')->willReturn(62);
        $twig = new Environment(new ArrayLoader([
            't' => '{% set menu = masilia_menu("main") %}{% for item in menu.children %}<a href="{{ item.uri }}" target="{{ item.linkAttribute("target") }}">{{ item.label }}</a>{% endfor %}|{{ masilia_menu("menu_footer", 313) is null ? "none" : "some" }}',
        ]));
        $twig->addExtension(new MenuExtension($this->resolver(), new KnpMenuFactory(new MenuFactory()), $config));

        self::assertSame('<a href="https://docs.test" target="_blank">Docs</a>|none', $twig->render('t'));
        self::assertSame(['main:62', 'menu_footer:313'], $this->asked);
    }
}
