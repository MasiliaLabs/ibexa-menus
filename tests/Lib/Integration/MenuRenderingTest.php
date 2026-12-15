<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Integration;

use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Core\MVC\Symfony\View\LocationValueView;
use Ibexa\Core\Repository\Values\Content\Location;
use Knp\Menu\ItemInterface;
use Knp\Menu\MenuFactory;
use Masilia\Contracts\IbexaMenus\MenuResolver;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\ResolvedItem;
use Masilia\Contracts\IbexaMenus\Value\ResolvedMenu;
use Masilia\IbexaMenus\Integration\BlocksMenuProvider;
use Masilia\IbexaMenus\Knp\KnpMenuFactory;
use Masilia\IbexaMenus\Knp\LocationPath;
use Masilia\IbexaMenus\Twig\MenuExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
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

            return $this->menu($type);
        });
        $resolver->method('resolveCurrent')->willReturnCallback(function (string $type): ?ResolvedMenu {
            $this->asked[] = $type.':current';

            return $this->menu($type);
        });

        return $resolver;
    }

    private function menu(string $type): ?ResolvedMenu
    {
        return $type === 'main' ? new ResolvedMenu(7, 'Main', [new ResolvedItem(1, ItemKind::Link, 'Docs', 'Docs', 'https://docs.test', '_blank', [])]) : null;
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
        $twig = new Environment(new ArrayLoader([
            't' => '{% set menu = masilia_menu("main") %}{% for item in menu.children %}<a href="{{ item.uri }}" target="{{ item.linkAttribute("target") }}">{{ item.label }}</a>{% endfor %}|{{ masilia_menu("menu_footer", 313) is null ? "none" : "some" }}',
        ]));
        $twig->addExtension(new MenuExtension($this->resolver(), new KnpMenuFactory(new MenuFactory()), new LocationPath($this->createStub(LocationService::class))));

        self::assertSame('<a href="https://docs.test" target="_blank">Docs</a>|none', $twig->render('t'));
        self::assertSame(['main:current', 'menu_footer:313'], $this->asked, 'Without a root the menu is the one of the current siteaccess; with one, the one of that site.');
    }

    /** @param array<int, string> $paths the path of each location the stub knows */
    private function twig(string $template, array $paths = []): Environment
    {
        $locations = $this->createStub(LocationService::class);
        $locations->method('loadLocation')->willReturnCallback(static fn (int $id): Location => isset($paths[$id]) ? new Location(['id' => $id, 'pathString' => $paths[$id]]) : throw new \Ibexa\Core\Base\Exceptions\NotFoundException('location', $id));
        $twig = new Environment(new ArrayLoader(['t' => $template]));
        $twig->addExtension(new MenuExtension($this->trailResolver(), new KnpMenuFactory(new MenuFactory()), new LocationPath($locations)));

        return $twig;
    }

    private function trailResolver(): MenuResolver
    {
        $resolver = $this->createStub(MenuResolver::class);
        $resolver->method('resolveCurrent')->willReturn(new ResolvedMenu(7, 'Main', [
            new ResolvedItem(1, ItemKind::Content, 'about', 'About', 'https://x/about', null, ['locationId' => 105], [
                new ResolvedItem(2, ItemKind::Content, 'team', 'Team', 'https://x/team', null, ['locationId' => 106]),
            ]),
        ]));

        return $resolver;
    }

    private const string TRAIL = '{% for item in masilia_menu("main", null, page).children %}{{ item.label }}{{ item.current ? "*" : "" }}{{ item.extra("inTrail") ? "+" : "" }} {% for child in item.children %}{{ child.label }}{{ child.current ? "*" : "" }}{{ child.extra("inTrail") ? "+" : "" }}{% endfor %}{% endfor %}';

    public function testThePageThatIsShownIsMarkedWhenItsLocationIsGiven(): void
    {
        $twig = $this->twig(self::TRAIL, [106 => '/1/2/105/106/']);

        self::assertSame('About+ Team*+', $twig->render('t', ['page' => 106]));
    }

    public function testALocationObjectIsAsGoodAsItsId(): void
    {
        $twig = $this->twig(self::TRAIL);

        self::assertSame('About+ Team*+', $twig->render('t', ['page' => new Location(['id' => 106, 'pathString' => '/1/2/105/106/'])]));
    }

    public function testWithoutAThirdArgumentTheLocationOfTheViewOfTheRequestIsUsed(): void
    {
        $view = $this->createStub(LocationValueView::class);
        $view->method('getLocation')->willReturn(new Location(['id' => 105, 'pathString' => '/1/2/105/']));
        $app = new readonly class(new Request(attributes: ['view' => $view])) {
            public function __construct(private Request $request)
            {
            }

            public function getRequest(): Request
            {
                return $this->request;
            }
        };

        self::assertSame('About*+ Team', $this->twig('{% for item in masilia_menu("main").children %}{{ item.label }}{{ item.current ? "*" : "" }}{{ item.extra("inTrail") ? "+" : "" }} {% for child in item.children %}{{ child.label }}{{ child.current ? "*" : "" }}{{ child.extra("inTrail") ? "+" : "" }}{% endfor %}{% endfor %}')->render('t', ['app' => $app]));
    }

    public function testAPageThatCannotBeFoundOrNoPageMarksNothing(): void
    {
        self::assertSame('About Team', $this->twig(self::TRAIL)->render('t', ['page' => 999]));
        self::assertSame('About Team', $this->twig(self::TRAIL)->render('t', ['page' => null]));
        self::assertSame('About Team', $this->twig(self::TRAIL)->render('t'), 'a template with no request: no page');
    }
}
