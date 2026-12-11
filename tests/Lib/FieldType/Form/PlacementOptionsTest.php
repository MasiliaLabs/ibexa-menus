<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\FieldType\Form;

use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Masilia\Contracts\IbexaMenus\Value\Menu;
use Masilia\IbexaMenus\Api\ContentSummary;
use Masilia\IbexaMenus\FieldType\MenuItem\Form\EditContext;
use Masilia\IbexaMenus\FieldType\MenuItem\Form\ParentLocation;
use Masilia\IbexaMenus\FieldType\MenuItem\Form\PlacementOptions;
use Masilia\IbexaMenus\Placement\ItemLabels;
use Masilia\IbexaMenus\Security\MenuAccess;
use Masilia\IbexaMenus\Tests\Support\FakeContentSummaries;
use Masilia\IbexaMenus\Tests\Support\FixedAffectedMenus;
use Masilia\IbexaMenus\Tests\Support\MenusFixture;
use Masilia\IbexaMenus\Tests\Support\Permissions;
use PHPUnit\Framework\TestCase;

final class PlacementOptionsTest extends TestCase
{
    private MenusFixture $fixture;

    /** @var array<string, array{menu: int, about: int, page: int, group: int, tool: int}> */
    private array $menus = [];

    protected function setUp(): void
    {
        $this->fixture = new MenusFixture();
        // Two sites (the roots 62 and 313) and a menu for every site.
        $this->menus = [
            'site' => $this->fixture->menu('Site main', 'main', 62),
            'other' => $this->fixture->menu('Other site main', 'main', 313),
            'all' => $this->fixture->menu('All sites', 'menu_footer', null),
        ];
    }

    /** @param list<int> $already the menus the content is in */
    private function options(array $already = [], ?MenuAccess $access = null): PlacementOptions
    {
        $summaries = new FakeContentSummaries([184 => new ContentSummary(184, 'About us', 1840, true, false), 12 => new ContentSummary(12, 'Our team', 120, true, false)]);

        return new PlacementOptions($this->fixture->service, new FixedAffectedMenus($already), new ItemLabels($summaries), $access ?? Permissions::all($this->createStub(PermissionResolver::class)));
    }

    /** Under the page 184 (the item "About us" of the menus), in the site of the root 62. */
    private function context(?int $contentId = null, bool $main = true): EditContext
    {
        return new EditContext($contentId, [new ParentLocation(1840, [1, 2, 62, 1840], 184)], 'eng-GB', $main);
    }

    public function testTheMenusOfTheSiteAndOfEverySiteAreOfferedByName(): void
    {
        $built = $this->options()->build($this->context());

        self::assertSame(['All sites', 'Site main'], array_column($built['menus'], 'name'));
    }

    public function testOnlyTheMenusTheUserMayPlaceInAreOffered(): void
    {
        // The fixture menus are legacy menus (a root, no scope): "Site main" is the root 62 = site_group, "All sites" has no root.
        $none = Permissions::access($this->createStub(PermissionResolver::class), ['view' => true, 'place' => ['mattcch']]);

        self::assertSame([], array_column($this->options([], $none)->build($this->context())['menus'], 'name'), 'neither the site (not their siteaccess) nor every site (needs all of them)');
        $arabic = Permissions::access($this->createStub(PermissionResolver::class), ['place' => ['site_ar']]);
        self::assertSame(['Site main'], array_column($this->options([], $arabic)->build($this->context())['menus'], 'name'), 'one siteaccess of the site is enough for the menu of the site, not for the menu of every site');
        $site = Permissions::access($this->createStub(PermissionResolver::class), ['place' => true]);
        self::assertSame(['All sites', 'Site main'], array_column($this->options([], $site)->build($this->context())['menus'], 'name'));
    }

    public function testAMenuThePageIsInButTheUserMayOnlyViewIsShownReadOnly(): void
    {
        $viewer = Permissions::access($this->createStub(PermissionResolver::class), ['view' => true]);
        $built = $this->options([$this->menus['site']['menu']], $viewer)->build($this->context(12));

        self::assertSame(['Site main'], array_column($built['menus'], 'name'));
        self::assertSame([false], array_column($built['menus'], 'editable'));

        $built = $this->options([], Permissions::all($this->createStub(PermissionResolver::class)))->build($this->context());
        self::assertSame([true, true], array_column($built['menus'], 'editable'));
    }

    public function testTheNameOfThePageComesWithTheOptionsForItsNodeInTheMenuTree(): void
    {
        $named = new EditContext(12, [new ParentLocation(1840, [1, 2, 62, 1840], 184)], 'eng-GB', true, 'Our team');

        self::assertSame('Our team', $this->options()->build($named)['label']);
        self::assertSame('', $this->options()->build($this->context())['label'], 'a page that is not created yet has no name');
    }

    public function testAMenuTheContentIsInIsOfferedWhateverItsSite(): void
    {
        $built = $this->options([$this->menus['other']['menu']])->build($this->context(12));

        self::assertSame(['All sites', 'Other site main', 'Site main'], array_column($built['menus'], 'name'));
    }

    private function menuOf(string $key): Menu
    {
        return $this->fixture->service->loadMenu($this->menus[$key]['menu']);
    }

    public function testMenusComeWithoutTheirItemsUnlessThePageIsInThemSoTheFormStaysSmall(): void
    {
        $built = $this->options([$this->menus['site']['menu']])->build($this->context(12));

        $byName = array_column($built['menus'], null, 'name');
        self::assertSame([false, true], [$byName['All sites']['loaded'], $byName['Site main']['loaded']]);
        self::assertSame([], $byName['All sites']['items'], 'the items of a menu the page is not in are fetched when the menu is ticked');
        self::assertNotSame([], $byName['Site main']['items'], 'the menu the page is in is shown at once');
        self::assertSame([184], $built['parentContentIds'], 'the widget hands the parents to the route of a menu');
    }

    public function testTheItemsOfAMenuAreNestedWithALabelAndAKind(): void
    {
        $menu = $this->options()->forMenu($this->menuOf('site'), 'eng-GB', []);

        self::assertTrue($menu['loaded']);
        $items = $menu['items'];
        self::assertSame(['Home', 'About us', 'Tools'], array_column($items, 'label'));
        self::assertSame(['link', 'content', 'container'], array_column($items, 'kind'));
        self::assertSame(['Our team'], array_column($items[1]['children'], 'label'));
        self::assertSame(['Docs'], array_column($items[2]['children'], 'label'));
    }

    public function testAChildPageIsOfferedTheItemOfItsParentPageAsDefault(): void
    {
        $options = $this->options();

        self::assertSame([$this->menus['site']['about']], $options->forMenu($this->menuOf('site'), 'eng-GB', [184])['defaultParents'], 'the page 184 is the parent location content');
        self::assertSame([$this->menus['all']['about']], $options->forMenu($this->menuOf('all'), 'eng-GB', [184])['defaultParents']);
        self::assertSame([], $options->forMenu($this->menuOf('site'), 'eng-GB', [777])['defaultParents']);
    }

    public function testWhereTheContentIsNowComesFromTheMenusNotFromTheField(): void
    {
        $built = $this->options([$this->menus['all']['menu'], $this->menus['site']['menu']])->build($this->context(12));

        $site = $this->menus['site'];
        self::assertSame([
            ['id' => $this->menus['all']['page'], 'menuId' => $this->menus['all']['menu'], 'parentId' => $this->menus['all']['about'], 'position' => 0],
            ['id' => $site['page'], 'menuId' => $site['menu'], 'parentId' => $site['about'], 'position' => 0],
        ], $built['current']);
        self::assertSame([], $this->options()->build($this->context())['current'], 'a content that does not exist has no place');
    }

    public function testOnlyTheMainLanguageEdits(): void
    {
        self::assertTrue($this->options()->build($this->context())['editable']);
        $other = $this->options()->build($this->context(12, false));
        self::assertFalse($other['editable']);
        self::assertSame('eng-GB', $other['language']);
    }

    public function testNoMenuIsOfferedWhenThereAreNoneForTheSite(): void
    {
        $built = $this->options()->build(new EditContext(null, [new ParentLocation(9, [1, 900, 9], 99)], 'eng-GB', true));

        self::assertSame(['All sites'], array_column($built['menus'], 'name'));
    }
}
