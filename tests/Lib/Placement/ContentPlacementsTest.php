<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Placement;

use Masilia\IbexaMenus\Api\ContentSummary;
use Masilia\IbexaMenus\Placement\ContentPlacements;
use Masilia\IbexaMenus\Placement\ItemLabels;
use Masilia\IbexaMenus\Tests\Support\FakeContentSummaries;
use Masilia\IbexaMenus\Tests\Support\FixedAffectedMenus;
use Masilia\IbexaMenus\Tests\Support\MenusFixture;
use PHPUnit\Framework\TestCase;

final class ContentPlacementsTest extends TestCase
{
    private function labels(): ItemLabels
    {
        return new ItemLabels(new FakeContentSummaries([184 => new ContentSummary(184, 'About us', 1840, true, false), 12 => new ContentSummary(12, 'Our team', 120, true, false)]));
    }

    public function testALabelIsTheOwnTextByLanguageThenAnyThenTheNameOfTheContent(): void
    {
        $fixture = new MenusFixture();
        $ids = $fixture->menu('Main', 'main', 62);
        $tree = $fixture->service->loadTree($ids['menu']);

        $labels = $this->labels()->of($tree->items, ['fre-FR', 'eng-GB']);

        self::assertSame('Accueil', $labels[$tree->items[0]->id], 'the first language that has a text');
        self::assertSame('About us', $labels[$ids['about']], 'a page has the name of its content');
        self::assertSame('Our team', $labels[$ids['page']], 'also under another item');
        self::assertSame('Docs', $labels[$ids['tool']]);
        self::assertSame('Home', $this->labels()->of($tree->items, ['ger-DE'])[$tree->items[0]->id], 'a language that has none: the first text there is');
    }

    public function testAContentWhoseNameIsNotKnownIsTheNumberOfItsItem(): void
    {
        $fixture = new MenusFixture();
        $ids = $fixture->menu('Main', 'main', 62);

        $labels = (new ItemLabels(new FakeContentSummaries([])))->of($fixture->service->loadTree($ids['menu'])->items, ['eng-GB']);

        self::assertSame('#'.$ids['about'], $labels[$ids['about']]);
    }

    public function testTheMenusThatAContentIsInAreListedWithItsPlaceAndTheNamesAboveIt(): void
    {
        $fixture = new MenusFixture();
        $zeta = $fixture->menu('Zeta menu', 'main', 62);
        $alpha = $fixture->menu('Alpha menu', 'menu_footer', 62);
        $placements = new ContentPlacements($fixture->service, new FixedAffectedMenus([$zeta['menu'], $alpha['menu'], 4040]), $this->labels());

        $found = $placements->of(12, ['eng-GB']);

        self::assertCount(2, $found, 'a menu that does not exist any more is left out');
        self::assertSame(['Alpha menu', 'Zeta menu'], [$found[0]->menuName, $found[1]->menuName]);
        self::assertSame([$alpha['menu'], $alpha['page'], $alpha['about'], 0, ['About us']], [$found[0]->menuId, $found[0]->itemId, $found[0]->parentId, $found[0]->position, $found[0]->trail]);
    }

    public function testAContentThatIsInNoMenuHasNoPlacement(): void
    {
        $fixture = new MenusFixture();
        $ids = $fixture->menu('Main', 'main', 62);

        self::assertSame([], (new ContentPlacements($fixture->service, new FixedAffectedMenus([$ids['menu']]), $this->labels()))->of(999, ['eng-GB']));
        self::assertSame([], (new ContentPlacements($fixture->service, new FixedAffectedMenus([]), $this->labels()))->of(12, ['eng-GB']));
    }
}
