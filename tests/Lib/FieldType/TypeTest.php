<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\FieldType;

use Ibexa\Contracts\Core\Persistence\Content\FieldValue;
use Ibexa\Contracts\Core\Repository\Values\ContentType\FieldDefinition;
use Ibexa\Core\FieldType\ValidationError;
use Masilia\Contracts\IbexaMenus\Exception\MenuNotFound;
use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\Contracts\IbexaMenus\Value\Menu;
use Masilia\Contracts\IbexaMenus\Value\MenuTree;
use Masilia\Contracts\IbexaMenus\Value\Placement;
use Masilia\IbexaMenus\FieldType\MenuItem\Type;
use Masilia\IbexaMenus\FieldType\MenuItem\Value;
use Masilia\IbexaMenus\FieldType\MenuItem\ValueConverter;
use PHPUnit\Framework\TestCase;

final class TypeTest extends TestCase
{
    /**
     * Menu 4: 1 > [2 > [3], 5]; 6. Menu 5: 10.
     *
     * @param list<Item> $items
     */
    private static function link(int $id, array $items = []): Item
    {
        return new Item($id, 'r'.$id, ItemKind::Link, LocalizedText::of(['eng-GB' => 'x']), LocalizedText::of(['eng-GB' => '/']), null, true, null, $items);
    }

    private function type(): Type
    {
        $trees = [
            4 => [self::link(1, [self::link(2, [self::link(3)]), self::link(5)]), self::link(6)],
            5 => [self::link(10)],
        ];
        $menus = $this->createStub(MenuService::class);
        $menus->method('loadTree')->willReturnCallback(static function (int $id) use ($trees): MenuTree {
            if (!isset($trees[$id])) {
                throw MenuNotFound::withId($id);
            }

            return new MenuTree(new Menu($id, 'r', 'Menu '.$id, null, null, 0), 'v', $trees[$id]);
        });

        return new Type(new ValueConverter(), $menus);
    }

    private function definition(bool $required = false): FieldDefinition
    {
        return new \Ibexa\Core\Repository\Values\ContentType\FieldDefinition(['isRequired' => $required]);
    }

    /** @return list<string> the target of each error */
    private function targets(Value $value): array
    {
        return array_map(static fn (ValidationError $error): string => (string) $error->getTarget(), $this->type()->validate($this->definition(), $value));
    }

    public function testItIsTheFieldMenuitem(): void
    {
        self::assertSame('menuitem', $this->type()->getFieldTypeIdentifier());
        self::assertSame('', $this->type()->getName(new Value(), $this->definition(), 'eng-GB'));
        self::assertTrue($this->type()->isSearchable());
    }

    public function testNoPlacementIsAnEmptyValueAndWritesNull(): void
    {
        self::assertTrue($this->type()->isEmptyValue(new Value()));
        self::assertFalse($this->type()->isEmptyValue(new Value(new Placement(null, 4, null, 0))));
        self::assertNull($this->type()->toHash(new Value()));
        self::assertEquals(new Value(), $this->type()->getEmptyValue());
    }

    public function testAnEmptyValueIsValidWhateverTheDefinition(): void
    {
        // That a required field is filled is checked by Ibexa, with isEmptyValue().
        self::assertSame([], $this->type()->validate($this->definition(true), new Value()));
    }

    public function testValidPlacementsHaveNoError(): void
    {
        self::assertSame([], $this->targets(new Value(
            new Placement(null, 4, null, 0),
            new Placement(null, 5, 10, 0),
        )));
        self::assertSame([], $this->targets(new Value(new Placement(null, 4, 3, 0), new Placement(2, 4, 1, 0), new Placement(3, 4, 6, 0))));
    }

    public function testAMenuThatDoesNotExistIsRefused(): void
    {
        self::assertSame(['[placements][1]'], $this->targets(new Value(new Placement(null, 4, null, 0), new Placement(null, 99, null, 0))));
    }

    public function testAParentMustBeInTheMenuOfThePlacement(): void
    {
        // 10 is an item of the menu 5, not of the menu 4; 77 is nowhere.
        self::assertSame(['[placements][0]', '[placements][1]'], $this->targets(new Value(new Placement(null, 4, 10, 0), new Placement(null, 4, 77, 0))));
    }

    public function testAnItemCannotBeItsOwnParentNorBelowItself(): void
    {
        self::assertSame(['[placements][0]'], $this->targets(new Value(new Placement(2, 4, 2, 0))), 'its own parent');
        self::assertSame(['[placements][0]'], $this->targets(new Value(new Placement(1, 4, 3, 0))), 'a descendant (3 is below 2, below 1)');
        self::assertSame(['[placements][0]'], $this->targets(new Value(new Placement(1, 4, 5, 0))), 'a child');
        self::assertSame([], $this->targets(new Value(new Placement(3, 4, 1, 0))), 'an ancestor is fine');
        self::assertSame([], $this->targets(new Value(new Placement(5, 4, 2, 0))), 'a sibling subtree is fine');
    }

    public function testTwiceUnderTheSameParentOfAMenuIsRefused(): void
    {
        self::assertSame(['[placements][1]'], $this->targets(new Value(new Placement(null, 4, 1, 0), new Placement(null, 4, 1, 1))));
        self::assertSame(['[placements][1]'], $this->targets(new Value(new Placement(null, 4, null, 0), new Placement(null, 4, null, 1))), 'twice at the first level');
        self::assertSame([], $this->targets(new Value(new Placement(null, 4, 1, 0), new Placement(null, 4, 2, 0), new Placement(null, 5, null, 0))));
    }

    public function testEveryProblemIsReported(): void
    {
        // The menu that does not exist; the item that is its own parent; the 3rd and the 4th under the parent 2 where the 2nd already is.
        self::assertCount(4, $this->type()->validate($this->definition(), new Value(
            new Placement(null, 99, null, 0),
            new Placement(2, 4, 2, 0),
            new Placement(null, 4, 2, 0),
            new Placement(null, 4, 2, 1),
        )));
    }

    public function testAnInputThatIsAListOfPlacementsOrHashesIsAccepted(): void
    {
        $type = $this->type();

        $value = $type->acceptValue([new Placement(null, 4, null, 0), ['menuId' => 5, 'parentId' => 10, 'position' => 2, 'moved' => true]]);

        self::assertInstanceOf(Value::class, $value);
        self::assertEquals([new Placement(null, 4, null, 0), new Placement(null, 5, 10, 2, true)], $value->placements);
        self::assertEquals(new Value(), $type->acceptValue([]));
    }

    public function testTheValueGoesToTheDatabaseAndComesBack(): void
    {
        $type = $this->type();
        $value = new Value(new Placement(25, 4, null, 1), new Placement(null, 5, 10, 0, true));

        $stored = $type->toPersistenceValue($value);
        $back = $type->fromPersistenceValue(new FieldValue(['data' => $stored->data]));

        self::assertEquals($value, $back);
        self::assertNull($type->toPersistenceValue(new Value())->data);
        self::assertEquals(new Value(), $type->fromPersistenceValue(new FieldValue(['data' => null])));
    }
}
