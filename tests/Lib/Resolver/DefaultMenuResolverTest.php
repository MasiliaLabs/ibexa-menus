<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Resolver;

use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\Contracts\IbexaMenus\Value\Menu;
use Masilia\Contracts\IbexaMenus\Value\MenuTree;
use Masilia\Contracts\IbexaMenus\Value\ResolvedItem;
use Masilia\IbexaMenus\Resolver\ContentLink;
use Masilia\IbexaMenus\Resolver\ContentLinkResolver;
use Masilia\IbexaMenus\Resolver\DefaultMenuResolver;
use Masilia\IbexaMenus\Resolver\ResolverContext;
use Masilia\IbexaMenus\Tests\Support\Installation;
use PHPUnit\Framework\TestCase;

final class DefaultMenuResolverTest extends TestCase
{
    private int $nextId = 1;

    private function text(string $text, string $language = 'fre-FR'): LocalizedText
    {
        return LocalizedText::of([$language => $text]);
    }

    /** @param list<Item> $children */
    private function link(string $name, ?string $url, array $children = [], bool $active = true, ?string $target = null): Item
    {
        return new Item($this->nextId++, 'r'.$this->nextId, ItemKind::Link, LocalizedText::fromStorage($name), LocalizedText::fromStorage($url ?? ''), $target, $active, null, $children);
    }

    /** @param list<Item> $children */
    private function group(string $name, array $children): Item
    {
        return new Item($this->nextId++, 'r'.$this->nextId, ItemKind::Container, LocalizedText::fromStorage($name), LocalizedText::empty(), null, true, null, $children);
    }

    /** @param list<Item> $children */
    private function content(int $contentId, ?LocalizedText $label = null, bool $active = true, array $children = []): Item
    {
        return new Item($this->nextId++, 'r'.$this->nextId, ItemKind::Content, $label ?? LocalizedText::empty(), LocalizedText::empty(), null, $active, $contentId, $children);
    }

    /**
     * @param list<Item>   $items
     * @param list<int>    $visible   content ids that the visitor can see
     * @param list<string> $languages
     */
    private function resolver(array $items, array $visible = [], array $languages = ['fre-FR', 'eng-GB'], ?array &$asked = null): DefaultMenuResolver
    {
        $menu = new Menu(7, 'menu-remote', 'Main', 'main', 62, 0);
        $menus = $this->createStub(MenuService::class);
        $menus->method('findMenu')->willReturnCallback(static fn (string $type, int $root): ?Menu => $type === 'main' && $root === 62 ? $menu : null);
        $menus->method('loadTree')->willReturn(new MenuTree($menu, 'v', $items));

        $links = new class($visible, $asked) implements ContentLinkResolver {
            /** @param list<int> $visible */
            public function __construct(private readonly array $visible, private ?array &$asked)
            {
            }

            public function find(array $contentIds, array $languages, ?string $siteAccess): array
            {
                $this->asked = ['ids' => $contentIds, 'languages' => $languages, 'siteAccess' => $siteAccess];
                $found = [];
                foreach ($contentIds as $id) {
                    if (\in_array($id, $this->visible, true)) {
                        $found[$id] = new ContentLink($id, 1000 + $id, 'loc-'.$id, 'Page '.$id, 'https://site.test/page-'.$id, '/1/2/'.(1000 + $id).'/');
                    }
                }

                return $found;
            }
        };

        $context = new readonly class($languages) implements ResolverContext {
            /** @param list<string> $languages */
            public function __construct(private array $languages)
            {
            }

            public function languages(): array
            {
                return $this->languages;
            }

            public function siteAccess(): ?string
            {
                return 'site_fr';
            }

            public function rootLocationId(): ?int
            {
                return 62;
            }

            public function userId(): ?int
            {
                return null;
            }

            public function cacheTtl(): int
            {
                return 60;
            }
        };

        return new DefaultMenuResolver($menus, $links, $context, Installation::scopes());
    }

    /** @param list<ResolvedItem> $items @return list<string> */
    private static function labels(array $items): array
    {
        return array_map(static fn (ResolvedItem $item): string => $item->label.($item->children === [] ? '' : '['.implode(',', self::labels($item->children)).']'), $items);
    }

    public function testNoMenuOfThatTypeForThatSiteIsNull(): void
    {
        self::assertNull($this->resolver([])->resolve('menu_footer', 62));
        self::assertNull($this->resolver([])->resolve('main', 99));
    }

    public function testTheSiteaccessAndTheLanguagesAreGivenToTheLookup(): void
    {
        $asked = null;
        $this->resolver([$this->content(5, children: [$this->content(6)])], [5, 6], ['fre-FR'], $asked)->resolve('main', 62);

        self::assertSame(['ids' => [5, 6], 'languages' => ['fre-FR'], 'siteAccess' => 'site_fr'], $asked);
    }

    public function testAContentItemTakesTheNameAndAddressOfTheContent(): void
    {
        $menu = $this->resolver([$this->content(5)], [5])->resolve('main', 62);

        self::assertNotNull($menu);
        self::assertSame(7, $menu->menuId);
        $item = $menu->items[0];
        self::assertSame('location-1005', $item->name);
        self::assertSame('Page 5', $item->label);
        self::assertSame('https://site.test/page-5', $item->uri);
        self::assertSame(5, $item->extras['contentId']);
        self::assertSame(1005, $item->extras['locationId']);
        self::assertSame('loc-5', $item->extras['locationRemoteId']);
        self::assertSame('/1/2/1005/', $item->extras['locationPath']);
        self::assertSame('contentmenuitem', $item->extras['kind']);
    }

    public function testALabelOverrideWinsInItsLanguageOnly(): void
    {
        $item = $this->content(5, LocalizedText::of(['fre-FR' => 'Accueil']));

        self::assertSame('Accueil', $this->resolver([$item], [5], ['fre-FR', 'eng-GB'])->resolve('main', 62)?->items[0]->label);
        self::assertSame('Page 5', $this->resolver([$item], [5], ['eng-GB'])->resolve('main', 62)?->items[0]->label);
    }

    public function testContentThatTheVisitorCannotSeeIsLeftOutWithWhatIsBelowIt(): void
    {
        $menu = $this->resolver([
            $this->content(1),
            $this->content(2, children: [$this->content(3)]),
            $this->link('Contact', '/contact'),
        ], [1, 3])->resolve('main', 62);

        self::assertSame(['Page 1', 'Contact'], self::labels($menu?->items ?? []));
    }

    public function testAnEmptyGroupIsLeftOut(): void
    {
        $menu = $this->resolver([
            $this->group('Gone', [$this->content(2)]),
            $this->group('Kept', [$this->content(1), $this->content(2)]),
        ], [1])->resolve('main', 62);

        self::assertSame(['Kept[Page 1]'], self::labels($menu?->items ?? []));
        self::assertNull($menu?->items[0]->uri);
    }

    public function testAnInactiveItemHasNoAddressButStaysInTheMenu(): void
    {
        $menu = $this->resolver([$this->link('Off', '/off', active: false), $this->content(1, active: false)], [1])->resolve('main', 62);

        self::assertCount(2, $menu?->items ?? []);
        self::assertNull($menu?->items[0]->uri);
        self::assertNull($menu?->items[1]->uri);
        self::assertSame('Page 1', $menu?->items[1]->label);
    }

    public function testALinkKeepsItsAddressAndItsTarget(): void
    {
        $menu = $this->resolver([$this->link('Docs', 'https://docs.test', target: '_blank')])->resolve('main', 62);

        self::assertSame('https://docs.test', $menu?->items[0]->uri);
        self::assertSame('_blank', $menu?->items[0]->target);
        self::assertSame('Docs', $menu?->items[0]->name);
    }

    public function testALegacyNameAndAddressStoredAsPlainTextAreShownInEveryLanguage(): void
    {
        // A name that was a plain string in the table, as the menu manager of Novactive wrote it.
        $menu = $this->resolver([$this->link('Accueil', '/')], [], ['eng-GB'])->resolve('main', 62);

        self::assertSame('Accueil', $menu?->items[0]->label);
        self::assertSame('/', $menu?->items[0]->uri);
    }

    public function testAnItemWithoutATextInTheLanguageOfTheVisitorIsLeftOut(): void
    {
        $item = new Item(1, 'r', ItemKind::Link, $this->text('Seulement'), $this->text('/'), null, true, null, []);

        self::assertSame([], $this->resolver([$item], [], ['eng-GB'])->resolve('main', 62)?->items);
    }
}
