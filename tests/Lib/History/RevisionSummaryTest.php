<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\History;

use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\IbexaMenus\History\RevisionSummary;
use PHPUnit\Framework\TestCase;

final class RevisionSummaryTest extends TestCase
{
    /** @param list<Item> $children */
    private function item(int $id, string $name = 'Item', array $children = [], string $url = '/', ?int $contentId = null): Item
    {
        return new Item($id, 'r'.$id, $contentId === null ? ItemKind::Link : ItemKind::Content, LocalizedText::of(['eng-GB' => $name]), LocalizedText::of(['eng-GB' => $url]), null, true, $contentId, $children);
    }

    /**
     * @param list<Item> $before
     * @param list<Item> $after
     *
     * @return array{added: int, removed: int, moved: int, changed: int, header: bool}
     */
    private function between(array $before, array $after, bool $header = false): array
    {
        return RevisionSummary::between($before, $after, $header);
    }

    public function testNothingChangedIsEmpty(): void
    {
        $tree = [$this->item(1), $this->item(2, children: [$this->item(3)])];

        self::assertTrue(RevisionSummary::isEmpty($this->between($tree, $tree)));
    }

    public function testItemsAddedAndRemovedAreCountedWhereverTheyAre(): void
    {
        $before = [$this->item(1), $this->item(2, children: [$this->item(3)])];
        $after = [$this->item(1), $this->item(2, children: [$this->item(4), $this->item(5)])];

        self::assertSame(['added' => 2, 'removed' => 1, 'moved' => 0, 'changed' => 0, 'header' => false], $this->between($before, $after));
    }

    public function testWhatAnItemSaysIsWhatChangesIt(): void
    {
        $before = [$this->item(1, 'Home'), $this->item(2, 'Docs', url: '/docs'), $this->item(3, 'Team', contentId: 12)];
        $after = [$this->item(1, 'Welcome'), $this->item(2, 'Docs', url: '/documents'), $this->item(3, 'Team', contentId: 13)];

        self::assertSame(3, $this->between($before, $after)['changed']);
        self::assertSame(0, $this->between($before, $before)['changed']);
    }

    public function testAnItemMovedToAnotherParentIsMovedOnce(): void
    {
        $before = [$this->item(1), $this->item(2, children: [$this->item(3)])];
        $after = [$this->item(1, children: [$this->item(3)]), $this->item(2)];

        self::assertSame(['added' => 0, 'removed' => 0, 'moved' => 1, 'changed' => 0, 'header' => false], $this->between($before, $after));
    }

    public function testOneItemDraggedAmongItsSiblingsIsOneMoveNotOneForEachSiblingItPassed(): void
    {
        $before = [$this->item(1), $this->item(2), $this->item(3), $this->item(4)];

        self::assertSame(1, $this->between($before, [$this->item(2), $this->item(3), $this->item(4), $this->item(1)])['moved'], 'the first goes last');
        self::assertSame(1, $this->between($before, [$this->item(1), $this->item(4), $this->item(2), $this->item(3)])['moved'], 'the last goes second');
        self::assertSame(2, $this->between($before, [$this->item(2), $this->item(1), $this->item(4), $this->item(3)])['moved'], 'two pairs swapped');
    }

    public function testAnItemAddedOrRemovedInTheMiddleDoesNotMakeItsSiblingsMoved(): void
    {
        $before = [$this->item(1), $this->item(2), $this->item(3)];

        self::assertSame(0, $this->between($before, [$this->item(1), $this->item(9), $this->item(2), $this->item(3)])['moved']);
        self::assertSame(0, $this->between($before, [$this->item(1), $this->item(3)])['moved']);
    }

    public function testASettingsOnlyChangeIsNotEmpty(): void
    {
        $tree = [$this->item(1)];
        $summary = $this->between($tree, $tree, true);

        self::assertTrue($summary['header']);
        self::assertFalse(RevisionSummary::isEmpty($summary));
    }
}
