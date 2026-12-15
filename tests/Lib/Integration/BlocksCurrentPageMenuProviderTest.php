<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Integration;

use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Core\Repository\Values\Content\Location;
use Knp\Menu\ItemInterface;
use Knp\Menu\MenuFactory;
use Masilia\Contracts\IbexaBlocks\CurrentPageMenuProvider;
use Masilia\Contracts\IbexaMenus\MenuResolver;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\ResolvedItem;
use Masilia\Contracts\IbexaMenus\Value\ResolvedMenu;
use Masilia\IbexaMenus\Integration\BlocksCurrentPageMenuProvider;
use Masilia\IbexaMenus\Knp\KnpMenuFactory;
use Masilia\IbexaMenus\Knp\LocationPath;
use PHPUnit\Framework\TestCase;

/** The layout of ibexa-blocks 0.15 and later: the menu of the siteaccess, with the page that is shown marked. */
final class BlocksCurrentPageMenuProviderTest extends TestCase
{
    /** @var list<string> */
    private array $asked = [];

    protected function setUp(): void
    {
        if (!interface_exists(CurrentPageMenuProvider::class)) {
            self::markTestSkipped('The installed ibexa-blocks has no CurrentPageMenuProvider (0.15).');
        }
        $this->asked = [];
    }

    private function provider(): BlocksCurrentPageMenuProvider
    {
        $resolver = $this->createStub(MenuResolver::class);
        $menu = static fn (string $type): ?ResolvedMenu => $type === 'main'
            ? new ResolvedMenu(7, 'Main', [new ResolvedItem(1, ItemKind::Content, 'location-105', 'About', 'https://x/about', null, ['locationId' => 105], [
                new ResolvedItem(2, ItemKind::Content, 'location-106', 'Team', 'https://x/team', null, ['locationId' => 106]),
            ]), new ResolvedItem(3, ItemKind::Link, 'Docs', 'Docs', '/docs', null, ['kind' => ItemKind::Link->value])])
            : null;
        $resolver->method('resolveCurrent')->willReturnCallback(function (string $type) use ($menu): ?ResolvedMenu {
            $this->asked[] = $type.':current';

            return $menu($type);
        });
        $resolver->method('resolve')->willReturnCallback(function (string $type, int $root) use ($menu): ?ResolvedMenu {
            $this->asked[] = $type.':'.$root;

            return $menu($type);
        });

        return new BlocksCurrentPageMenuProvider($resolver, new KnpMenuFactory(new MenuFactory()), new LocationPath($this->createStub(LocationService::class)));
    }

    public function testTheMenuIsTheOneOfTheSiteaccessWithThePageAndItsTrailMarked(): void
    {
        $menu = $this->provider()->menuFor('main', new Location(['id' => 106, 'pathString' => '/1/2/105/106/']));

        self::assertInstanceOf(ItemInterface::class, $menu);
        $about = $menu->getChild('item-1');
        $team = $about?->getChild('item-2');
        self::assertNotNull($team);
        self::assertTrue($team->isCurrent());
        self::assertNotTrue($about->isCurrent());
        self::assertTrue($about->getExtra('inTrail'), 'the parent of the page is on the way to it');
        self::assertSame(['main:current'], $this->asked, 'no root: the siteaccess says which menu');
    }

    public function testALinkThatIsTheAddressOfThePageShownIsMarkedToo(): void
    {
        $menu = $this->provider()->menuFor('main', null, '/docs/');

        self::assertInstanceOf(ItemInterface::class, $menu);
        self::assertTrue($menu->getChild('item-3')?->isCurrent(), 'a link has no location: its address is what says it is the page');
        self::assertNotTrue($menu->getChild('item-1')?->isCurrent());
    }

    public function testWithoutAPageNothingIsMarked(): void
    {
        $menu = $this->provider()->menuFor('main', null);

        self::assertInstanceOf(ItemInterface::class, $menu);
        self::assertNotTrue($menu->getChild('item-1')?->getExtra('inTrail'));
        self::assertNotTrue($menu->getChild('item-1')?->getChild('item-2')?->isCurrent());
    }

    public function testAMenuThatTheSiteDoesNotHaveIsNull(): void
    {
        self::assertNull($this->provider()->menuFor('menu_footer', null));
    }

    public function testACallerThatGivesTheRootOfASiteStillGetsTheMenuOfThatSite(): void
    {
        self::assertInstanceOf(ItemInterface::class, $this->provider()->menu('main', 62));
        self::assertSame(['main:62'], $this->asked);
    }
}
