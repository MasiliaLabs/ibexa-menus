<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Placement;

use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\Contracts\IbexaMenus\Value\Placement;
use Masilia\IbexaMenus\Placement\PlacementPlanner;
use PHPUnit\Framework\TestCase;

final class PlacementPlannerTest extends TestCase
{
    private const int CONTENT = 12;

    private PlacementPlanner $planner;

    protected function setUp(): void
    {
        $this->planner = new PlacementPlanner();
    }

    /** @param list<Item> $children */
    private function link(int $id, string $name, array $children = []): Item
    {
        return new Item($id, 'r'.$id, ItemKind::Link, LocalizedText::of(['eng-GB' => $name]), LocalizedText::of(['eng-GB' => '/'.$name]), '_blank', false, null, $children);
    }

    /** @param list<Item> $children */
    private function page(int $id, int $content, array $children = []): Item
    {
        return new Item($id, 'r'.$id, ItemKind::Content, LocalizedText::empty(), LocalizedText::empty(), null, true, $content, $children);
    }

    /**
     * 1 Home
     * 2 Group > [ 3 (this content) > [ 9 Child ], 4 Docs > [ 5 (other content) ] ]
     * 6 (this content) > [ 8 Sub ]
     * 7 (other content)
     *
     * @return list<Item>
     */
    private function tree(): array
    {
        return [
            $this->link(1, 'Home'),
            new Item(2, 'r2', ItemKind::Container, LocalizedText::of(['eng-GB' => 'Group']), LocalizedText::empty(), null, true, null, [
                $this->page(3, self::CONTENT, [$this->link(9, 'Child')]),
                $this->link(4, 'Docs', [$this->page(5, 99)]),
            ]),
            $this->page(6, self::CONTENT, [$this->link(8, 'Sub')]),
            $this->page(7, 55),
        ];
    }

    /** The tree as text: id(children), a new item as its key. */
    /** @param list<ItemDraft>|null $drafts */
    private function outline(?array $drafts): string
    {
        if ($drafts === null) {
            return 'unchanged';
        }

        return implode(' ', array_map(fn (ItemDraft $d): string => ($d->id ?? $d->key).($d->children === [] ? '' : '('.$this->outline($d->children).')'), $drafts));
    }

    /**
     * @param list<Placement>      $desired
     * @param list<Placement>|null $previous
     *
     * @return list<ItemDraft>|null
     */
    private function plan(array $desired, ?array $previous = []): ?array
    {
        return $this->planner->plan(self::CONTENT, $this->tree(), $desired, $previous);
    }

    public function testAValueThatChangesNothingWritesNothing(): void
    {
        self::assertNull($this->plan([new Placement(3, 4, 2, 0), new Placement(6, 4, null, 2)], [new Placement(3, 4, 2, 0), new Placement(6, 4, null, 2)]));
        self::assertNull($this->plan([]));
    }

    public function testAnItemThatIsNotMarkedMovedKeepsThePlaceTheAdminGaveIt(): void
    {
        // The value says the first level, first place: the item is in a group, at the end of the menu's order: it stays.
        self::assertNull($this->plan([new Placement(3, 4, null, 0), new Placement(6, 4, 1, 0)]));
    }

    public function testAnItemMarkedMovedGoesToItsParentAndPlaceWithWhatIsUnderIt(): void
    {
        self::assertSame('3(9) 1 2(4(5)) 6(8) 7', $this->outline($this->plan([new Placement(3, 4, null, 0, true)])));
        self::assertSame('1 2(3(9) 4(5 6(8))) 7', $this->outline($this->plan([new Placement(6, 4, 4, 1, true)])), 'under Docs, after its page; 3 is left where it was');
        self::assertSame('1 2(3(9) 4(5)) 7 6(8)', $this->outline($this->plan([new Placement(6, 4, null, 99, true)])), 'a place past the end is the end');
    }

    public function testAMoveUnderItselfOrUnderWhatIsNotInTheMenuIsLeftOut(): void
    {
        self::assertNull($this->plan([new Placement(6, 4, 8, 0, true)]), 'under its own child');
        self::assertNull($this->plan([new Placement(6, 4, 6, 0, true)]), 'under itself');
        self::assertNull($this->plan([new Placement(6, 4, 404, 0, true)]), 'under an item that is not in the menu');
    }

    public function testAPlacementOfAnotherContentOrOfNothingIsDropped(): void
    {
        self::assertNull($this->plan([new Placement(7, 4, null, 0, true)], [new Placement(7, 4, null, 3)]), 'the item of another content is not touched, even when the old value had it');
        self::assertNull($this->plan([new Placement(404, 4, null, 0, true)]), 'an item that is gone');
    }

    public function testAPlacementWithoutAnIdPutsTheContentInTheMenu(): void
    {
        $drafts = $this->plan([new Placement(null, 4, 4, 1)]);

        self::assertSame('1 2(3(9) 4(5 placement-1)) 6(8) 7', $this->outline($drafts));
        $new = $drafts[1]->children[1]->children[1];
        self::assertSame([ItemKind::Content, self::CONTENT, null, true], [$new->kind, $new->contentId, $new->id, $new->active]);
        self::assertTrue($new->name->isEmpty(), 'It has the name of its content: no text of its own.');
    }

    public function testThePlaceOfANewItemIsClampedAndAMissingParentIsTheFirstLevel(): void
    {
        self::assertSame('1 2(3(9) 4(placement-1 5)) 6(8) 7', $this->outline($this->plan([new Placement(null, 4, 4, -5)])), 'a place before the first is the first');
        self::assertSame('1 2(3(9) 4(5 placement-1)) 6(8) 7', $this->outline($this->plan([new Placement(null, 4, 4, 99)])), 'a place past the end is the end');
        self::assertSame('1 2(3(9) 4(5)) 6(8) 7 placement-1', $this->outline($this->plan([new Placement(null, 4, 404, 99)])), 'a parent that is not in the menu is the first level');
    }

    public function testTheSameValuePublishedAgainAddsNothing(): void
    {
        // Two items of the content exist, under Group (3) and at the first level (6): a value with no ids for those parents finds them.
        self::assertNull($this->plan([new Placement(null, 4, 2, 0), new Placement(null, 4, null, 0)]));
    }

    public function testTwiceTheSameParentInOneValueIsOneItem(): void
    {
        self::assertSame('1 2(3(9) 4(placement-1 5)) 6(8) 7', $this->outline($this->plan([new Placement(null, 4, 4, 0), new Placement(null, 4, 4, 1)])));
    }

    public function testAnItemTheEditorTookOffGoesAndWhatIsUnderItGoesUp(): void
    {
        // The previous value had 3 and 6; the new one has only 6: 3 goes, its child 9 takes its place in Group.
        self::assertSame('1 2(9 4(5)) 6(8) 7', $this->outline($this->plan([new Placement(6, 4, null, 2)], [new Placement(3, 4, 2, 0), new Placement(6, 4, null, 2)])));
        self::assertSame('1 2(9 4(5)) 8 7', $this->outline($this->plan([], [new Placement(3, 4, 2, 0), new Placement(6, 4, null, 2)])), 'both go: the children of 6 go to the first level');
    }

    public function testAPreviousPlacementWithoutAnIdHadTheItemUnderItsParent(): void
    {
        // The first publish stored the value with no id (the item did not exist): the item under Group (3) is the one it made.
        self::assertSame('1 2(9 4(5)) 6(8) 7', $this->outline($this->plan([], [new Placement(null, 4, 2, 0)])));
        self::assertNull($this->plan([], [new Placement(null, 4, 4, 0)]), 'a parent where the content has no item: nothing to remove');
        self::assertNull($this->plan([new Placement(null, 4, 2, 0)], [new Placement(null, 4, 2, 0)]), 'still asked for: kept');
    }

    public function testNothingIsRemovedWithoutThePreviousVersionThatHadIt(): void
    {
        self::assertNull($this->plan([], null), 'no previous version');
        self::assertNull($this->plan([], []), 'the previous value did not have them: the menu editor added them');
        self::assertSame('1 2(3(9) 4(5)) 8 7', $this->outline($this->plan([], [new Placement(6, 4, null, 2)])), 'only the one that was in the previous value');
    }

    public function testAnItemOfTheValueWithoutAnIdIsNotRemovedBecauseTheOldOneHadItsId(): void
    {
        // The old value had item 3 under Group; the new one asks for the content under Group with no id (the form did not carry it): same item.
        self::assertNull($this->plan([new Placement(null, 4, 2, 0), new Placement(6, 4, null, 2)], [new Placement(3, 4, 2, 0), new Placement(6, 4, null, 2)]));
    }

    public function testTheExistingItemsKeepTheirTextsTargetAndState(): void
    {
        $drafts = $this->plan([new Placement(null, 4, 1, 0)]);

        $home = $drafts[0];
        self::assertSame([1, ItemKind::Link, '_blank', false], [$home->id, $home->kind, $home->target, $home->active]);
        self::assertSame('Home', $home->name->get('eng-GB'));
        self::assertSame('/Home', $home->url->get('eng-GB'));
        self::assertNull($home->key);
        self::assertSame(self::CONTENT, $drafts[2]->contentId, 'A content item keeps its content.');
    }

    public function testADeletedContentLeavesNoItemAndItsChildrenGoUp(): void
    {
        self::assertSame('1 2(9 4(5)) 8 7', $this->outline($this->planner->withoutContent(self::CONTENT, $this->tree())));
        self::assertNull($this->planner->withoutContent(404, $this->tree()), 'the content is not in the menu');
    }
}
