<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Persistence;

use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\IbexaMenus\Persistence\Entity\ContainerMenuItem;
use Masilia\IbexaMenus\Persistence\Entity\ContentMenuItem;
use Masilia\IbexaMenus\Persistence\Entity\LinkMenuItem;
use Masilia\IbexaMenus\Persistence\Entity\Menu;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class MenuItemTest extends TestCase
{
    private function menu(): Menu
    {
        return new Menu('Main', 'main', 62);
    }

    public function testAMenuAndAnItemAlwaysHaveARemoteId(): void
    {
        $menu = $this->menu();
        $item = new LinkMenuItem($menu);

        self::assertSame(32, strlen($menu->remoteId()));
        self::assertSame(32, strlen($item->remoteId()));
        self::assertNotSame($item->remoteId(), (new LinkMenuItem($menu))->remoteId());
        self::assertSame('fixed', (new LinkMenuItem($menu, null, 0, 'fixed'))->remoteId());
    }

    public function testEachClassSaysItsKind(): void
    {
        $menu = $this->menu();

        self::assertSame(ItemKind::Link, (new LinkMenuItem($menu))->kind());
        self::assertSame(ItemKind::Container, (new ContainerMenuItem($menu))->kind());
        self::assertSame(ItemKind::Content, (new ContentMenuItem($menu))->kind());
    }

    public function testTheTextsAreStoredAsJsonByLanguageAndSwitchedOffIsKeptInTheOptions(): void
    {
        $item = new LinkMenuItem($this->menu());
        $item->describe(
            LocalizedText::of(['eng-GB' => 'Home', 'fre-FR' => 'Accueil']),
            LocalizedText::of(['eng-GB' => '/']),
            '_blank',
            false,
        );

        self::assertSame('Accueil', $item->name()->get('fre-FR'));
        self::assertSame('/', $item->url()->get('eng-GB'));
        self::assertSame('_blank', $item->target());
        self::assertFalse($item->isActive());

        $item->describe(LocalizedText::of(['eng-GB' => 'Home']), LocalizedText::empty(), null, true);
        self::assertTrue($item->isActive());
        self::assertNull($item->target());
        self::assertTrue($item->url()->isEmpty(), 'Clearing the address clears it.');
    }

    public function testAContentItemKeepsTheContentInBothPlaces(): void
    {
        $item = new ContentMenuItem($this->menu());
        $item->pointTo(42);
        $item->describe(LocalizedText::empty(), LocalizedText::of(['eng-GB' => '/ignored']), null, true);

        self::assertSame(42, $item->contentId());
        self::assertSame('content:42', $item->url()->get('eng-GB'), 'The first version of the table reads the content from url.');
        self::assertTrue($item->name()->isEmpty());
    }

    public function testARowWrittenWithoutContentIdStillGivesItsContent(): void
    {
        $item = new ContentMenuItem($this->menu());
        $property = new ReflectionProperty(\Masilia\IbexaMenus\Persistence\Entity\MenuItem::class, 'url');
        $property->setValue($item, 'content:1234');

        self::assertSame(1234, $item->contentId());

        $property->setValue($item, 'content:12x');
        self::assertNull($item->contentId());
        $property->setValue($item, null);
        self::assertNull($item->contentId());
    }

    public function testMovingSetsTheParentAndThePosition(): void
    {
        $menu = $this->menu();
        $group = new ContainerMenuItem($menu);
        $item = new LinkMenuItem($menu);

        $item->moveTo($group, 3);

        self::assertSame($group, $item->parent());
        self::assertSame(3, $item->position());
        $item->moveTo(null, 0);
        self::assertNull($item->parent());
        self::assertSame(0, $item->position());
    }
}
