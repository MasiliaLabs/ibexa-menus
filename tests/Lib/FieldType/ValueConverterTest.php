<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\FieldType;

use Ibexa\Contracts\Core\Persistence\Content\FieldValue;
use Ibexa\Core\Persistence\Legacy\Content\StorageFieldValue;
use Masilia\Contracts\IbexaMenus\Value\Placement;
use Masilia\IbexaMenus\FieldType\MenuItem\LegacyConverter;
use Masilia\IbexaMenus\FieldType\MenuItem\Value;
use Masilia\IbexaMenus\FieldType\MenuItem\ValueConverter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValueConverterTest extends TestCase
{
    private ValueConverter $converter;

    protected function setUp(): void
    {
        $this->converter = new ValueConverter();
    }

    /** @return array<mixed> */
    private static function legacy(): array
    {
        $json = file_get_contents(__DIR__.'/../../fixtures/field/menuitem_legacy_387.json');
        self::assertIsString($json);
        $hash = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($hash);

        return $hash;
    }

    public function testTheHashOfTheMenuManagerOfNovactiveIsRead(): void
    {
        // Two real fields of the dev site (content 387): the name, url, target, options and class of the item are no part of a placement.
        $value = $this->converter->fromHash(self::legacy());

        self::assertEquals([new Placement(25, 4, null, 1), new Placement(64, 5, 22, 1)], $value->placements);
    }

    public function testToHashAlwaysWritesTheFiveKeys(): void
    {
        $hash = $this->converter->toHash(new Value(new Placement(null, 4, null, 0), new Placement(64, 5, 22, 2, true)));

        self::assertSame([
            ['id' => null, 'menuId' => 4, 'parentId' => null, 'position' => 0, 'moved' => false],
            ['id' => 64, 'menuId' => 5, 'parentId' => 22, 'position' => 2, 'moved' => true],
        ], $hash);
        foreach ($hash as $entry) {
            self::assertSame(['id', 'menuId', 'parentId', 'position', 'moved'], array_keys($entry));
        }
    }

    public function testWhatIsWrittenIsReadBack(): void
    {
        $value = new Value(new Placement(25, 4, null, 0), new Placement(null, 5, 22, 3, true));

        self::assertEquals($value, $this->converter->fromHash($this->converter->toHash($value)));
    }

    public function testTheLegacyHashIsWrittenInTheNewShapeAndThenStaysTheSame(): void
    {
        $once = $this->converter->toHash($this->converter->fromHash(self::legacy()));
        $twice = $this->converter->toHash($this->converter->fromHash($once));

        self::assertSame($once, $twice);
        self::assertSame(['id' => 25, 'menuId' => 4, 'parentId' => null, 'position' => 1, 'moved' => false], $once[0]);
    }

    /** @return iterable<string, array{mixed}> */
    public static function noParent(): iterable
    {
        yield 'root' => ['root'];
        yield 'auto' => ['auto'];
        yield 'empty' => [''];
        yield 'null' => [null];
        yield 'zero' => [0];
        yield 'negative' => [-4];
        yield 'text' => ['abc'];
        yield 'float' => [1.5];
        yield 'list' => [[3]];
    }

    #[DataProvider('noParent')]
    public function testAParentThatIsNoItemIsNoParent(mixed $parent): void
    {
        $value = $this->converter->fromHash([['id' => 3, 'menuId' => 4, 'parentId' => $parent, 'position' => 0]]);

        self::assertNull($value->placements[0]->parentId);
    }

    public function testNumbersThatAreWrittenAsTextAreNumbers(): void
    {
        $value = $this->converter->fromHash([['id' => '3', 'menuId' => '4', 'parentId' => '22', 'position' => '5']]);

        self::assertEquals([new Placement(3, 4, 22, 5)], $value->placements);
    }

    /** @return iterable<string, array{mixed}> */
    public static function nothing(): iterable
    {
        yield 'null' => [null];
        yield 'string' => ['content:3'];
        yield 'number' => [12];
        yield 'empty list' => [[]];
        yield 'entries without a menu' => [[['id' => 3, 'parentId' => null], ['id' => 4, 'menuId' => 0], ['id' => 5, 'menuId' => 'root'], 'text', null]];
    }

    #[DataProvider('nothing')]
    public function testWhatIsNoPlacementGivesAnEmptyValue(mixed $hash): void
    {
        self::assertSame([], $this->converter->fromHash($hash)->placements);
    }

    public function testOnlyTheEntriesThatAreAPlacementAreKept(): void
    {
        $value = $this->converter->fromHash([['menuId' => 4], 'junk', ['menuId' => 'x'], ['id' => 9, 'menuId' => 5, 'position' => -2]]);

        self::assertEquals([new Placement(null, 4, null, 0), new Placement(9, 5, null, 0)], $value->placements, 'A negative position is the first.');
    }

    public function testOnlyTrueMeansMoved(): void
    {
        $value = $this->converter->fromHash([['menuId' => 4, 'moved' => 'yes'], ['menuId' => 4, 'moved' => 1], ['menuId' => 4, 'moved' => true]]);

        self::assertSame([false, false, true], array_map(static fn (Placement $p): bool => $p->moved, $value->placements));
    }

    public function testTheValuePrintsTheIdsOfTheItems(): void
    {
        self::assertSame('25, 64', (string) new Value(new Placement(25, 4, null, 0), new Placement(64, 5, 22, 0)));
        self::assertSame(', 7', (string) new Value(new Placement(null, 4, null, 0), new Placement(7, 5, null, 0)));
        self::assertSame('', (string) new Value());
    }

    public function testTheStoredTextOfTheLegacyFormatIsReadAsItIs(): void
    {
        $legacy = new LegacyConverter();
        $text = file_get_contents(__DIR__.'/../../fixtures/field/menuitem_legacy_387.json');
        $storage = new StorageFieldValue();
        $storage->dataText = $text;
        $fieldValue = new FieldValue();

        $legacy->toFieldValue($storage, $fieldValue);

        self::assertSame(self::legacy(), $fieldValue->data);
        self::assertCount(2, $this->converter->fromHash($fieldValue->data)->placements);
    }

    /** @return iterable<string, array{?string, mixed}> */
    public static function storedTexts(): iterable
    {
        yield 'null stored by the old package' => ['null', null];
        yield 'empty text' => ['', null];
        yield 'empty list' => ['[]', []];
    }

    #[DataProvider('storedTexts')]
    public function testEmptyStoredTextsAreEmptyValues(string $text, mixed $expected): void
    {
        $storage = new StorageFieldValue();
        $storage->dataText = $text;
        $fieldValue = new FieldValue();

        (new LegacyConverter())->toFieldValue($storage, $fieldValue);

        self::assertSame($expected, $fieldValue->data);
    }

    public function testAnEmptyFieldIsStoredAsNullAndTheHashAsJson(): void
    {
        $legacy = new LegacyConverter();

        $empty = new StorageFieldValue();
        $legacy->toStorageValue(new FieldValue(['data' => null]), $empty);
        self::assertSame('null', $empty->dataText, 'As the 168 empty fields that the old package wrote.');

        $filled = new StorageFieldValue();
        $legacy->toStorageValue(new FieldValue(['data' => $this->converter->toHash(new Value(new Placement(25, 4, null, 1)))]), $filled);
        self::assertSame('[{"id":25,"menuId":4,"parentId":null,"position":1,"moved":false}]', $filled->dataText);
    }
}
