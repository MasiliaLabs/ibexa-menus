<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Edit;

use InvalidArgumentException;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\IbexaMenus\Edit\TreeEdit;
use PHPUnit\Framework\TestCase;

final class TreeEditTest extends TestCase
{
    private static function draft(int $id, string $name, array $children = []): ItemDraft
    {
        return new ItemDraft(ItemKind::Container, LocalizedText::of(['eng-GB' => $name]), LocalizedText::empty(), null, true, null, $id, null, null, $children);
    }

    /** @return list<ItemDraft> 1 [ 2 [ 3 ], 4 ], 5 */
    private static function tree(): array
    {
        return [self::draft(1, 'A', [self::draft(2, 'B', [self::draft(3, 'C')]), self::draft(4, 'D')]), self::draft(5, 'E')];
    }

    /** @param list<ItemDraft> $drafts */
    private static function shape(array $drafts): string
    {
        return implode(',', array_map(static fn (ItemDraft $d): string => $d->id.($d->children === [] ? '' : '['.self::shape($d->children).']'), $drafts));
    }

    public function testFindAndLocate(): void
    {
        self::assertSame(3, TreeEdit::find(self::tree(), 3)?->id);
        self::assertNull(TreeEdit::find(self::tree(), 9));
        self::assertSame(['parentId' => 2, 'index' => 0], TreeEdit::locate(self::tree(), 3));
        self::assertSame(['parentId' => null, 'index' => 1], TreeEdit::locate(self::tree(), 5));
        self::assertNull(TreeEdit::locate(self::tree(), 9));
    }

    public function testInsertAtTheEndAtAPositionAndUnderAParent(): void
    {
        $new = static fn (int $id): array => [self::draft($id, 'N')];

        self::assertSame('1[2[3],4],5,6', self::shape(TreeEdit::insert(self::tree(), null, null, $new(6))));
        self::assertSame('6,1[2[3],4],5', self::shape(TreeEdit::insert(self::tree(), null, 0, $new(6))));
        self::assertSame('1[2[3],4],5,6', self::shape(TreeEdit::insert(self::tree(), null, 99, $new(6))), 'past the end is the end');
        self::assertSame('1[2[3],6,4],5', self::shape(TreeEdit::insert(self::tree(), 1, 1, $new(6))));
        self::assertSame('1[2[3,6],4],5', self::shape(TreeEdit::insert(self::tree(), 2, null, $new(6))));
    }

    public function testInsertUnderAnUnknownParentIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('There is no item 9');

        TreeEdit::insert(self::tree(), 9, null, [self::draft(6, 'N')]);
    }

    public function testDetachTakesAnItemWithWhatIsUnderIt(): void
    {
        [$rest, $item] = TreeEdit::detach(self::tree(), 2);

        self::assertSame('1[4],5', self::shape($rest));
        self::assertSame('2[3]', self::shape([$item ?? self::draft(0, '?')]));
        self::assertNull(TreeEdit::detach(self::tree(), 9)[1]);
    }

    public function testRemoveTakesTheChildrenOrPromotesThemInPlace(): void
    {
        self::assertSame('1[4],5', self::shape(TreeEdit::remove(self::tree(), [2])));
        self::assertSame('1[3,4],5', self::shape(TreeEdit::remove(self::tree(), [2], true)));
        self::assertSame('5', self::shape(TreeEdit::remove(self::tree(), [1, 3])));
        self::assertSame('2[3],4,5', self::shape(TreeEdit::remove(self::tree(), [1], true)));
    }

    public function testUpdateChangesOneItemAndKeepsTheRest(): void
    {
        $changed = TreeEdit::update(self::tree(), 3, static fn (ItemDraft $d): ItemDraft => new ItemDraft($d->kind, LocalizedText::of(['eng-GB' => 'Z']), $d->url, null, false, null, $d->id));

        self::assertSame('1[2[3],4],5', self::shape($changed));
        self::assertSame('Z', TreeEdit::find($changed, 3)?->name->get('eng-GB'));
        self::assertFalse(TreeEdit::find($changed, 3)?->active);
        self::assertSame('B', TreeEdit::find($changed, 2)?->name->get('eng-GB'));
    }

    public function testSiblings(): void
    {
        self::assertSame('1[2[3],4],5', self::shape(TreeEdit::siblings(self::tree(), null)));
        self::assertSame('3', self::shape(TreeEdit::siblings(self::tree(), 2)));
    }
}
