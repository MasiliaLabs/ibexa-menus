<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\FieldType\MenuItem;

use Ibexa\Contracts\Core\FieldType\Value as SPIValue;
use Ibexa\Contracts\Core\Persistence\Content\FieldValue as PersistenceValue;
use Ibexa\Contracts\Core\Repository\Values\ContentType\FieldDefinition;
use Ibexa\Core\FieldType\FieldType;
use Ibexa\Core\FieldType\ValidationError;
use Ibexa\Core\FieldType\Value as BaseValue;
use Masilia\Contracts\IbexaMenus\Exception\MenuNotFound;
use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\Placement;

/**
 * The field `menuitem`: where a content sits in the menus. Its identifier and its stored format are those of the menu manager of Novactive,
 * so that the content types and the contents of an existing site carry over.
 *
 * @internal
 */
final class Type extends FieldType
{
    public const string IDENTIFIER = 'menuitem';

    public function __construct(
        private readonly ValueConverter $converter,
        private readonly MenuService $menus,
    ) {
    }

    public function getFieldTypeIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    public function getName(SPIValue $value, FieldDefinition $fieldDefinition, string $languageCode): string
    {
        return '';
    }

    public function getEmptyValue(): Value
    {
        return new Value();
    }

    public function isEmptyValue(SPIValue $value): bool
    {
        return !$value instanceof Value || $value->placements === [];
    }

    /**
     * The menus exist; a parent is an item of the menu of the placement, and is not the item itself or something below it (the item
     * would be its own ancestor); a content is not twice under the same parent of the same menu. (That the field is filled when it is
     * required is checked by Ibexa, from {@see isEmptyValue()}.)
     *
     * @return list<ValidationError>
     */
    public function validate(FieldDefinition $fieldDefinition, SPIValue $value): array
    {
        if ($this->isEmptyValue($value)) {
            return [];
        }
        \assert($value instanceof Value);

        $errors = [];
        /** @var array<int, array<int, Item>> $items the items of each menu, by id */
        $items = [];
        $seen = [];
        foreach ($value->placements as $index => $placement) {
            $target = sprintf('[placements][%d]', $index);

            if (!isset($items[$placement->menuId])) {
                try {
                    $items[$placement->menuId] = self::flatten($this->menus->loadTree($placement->menuId)->items);
                } catch (MenuNotFound) {
                    $errors[] = new ValidationError('The menu %menu% does not exist.', null, ['%menu%' => $placement->menuId], $target);
                    $items[$placement->menuId] = [];
                    continue;
                }
            }

            $key = $placement->menuId.'/'.($placement->parentId ?? 0);
            if (isset($seen[$key])) {
                $errors[] = new ValidationError('The content is twice under the same parent of the menu %menu%.', null, ['%menu%' => $placement->menuId], $target);
            }
            $seen[$key] = true;

            if ($placement->parentId !== null) {
                $error = $this->parentError($placement, $items[$placement->menuId]);
                if ($error !== null) {
                    $errors[] = new ValidationError($error, null, ['%menu%' => $placement->menuId, '%parent%' => $placement->parentId], $target);
                }
            }
        }

        return $errors;
    }

    public function fromPersistenceValue(PersistenceValue $fieldValue): Value
    {
        return $this->fromHash($fieldValue->data);
    }

    public function fromHash($hash): Value
    {
        return $this->converter->fromHash($hash);
    }

    /** @return list<array{id: ?int, menuId: int, parentId: ?int, position: int, moved: bool}>|null */
    public function toHash(SPIValue $value): ?array
    {
        if (!$value instanceof Value || $this->isEmptyValue($value)) {
            return null;
        }

        return $this->converter->toHash($value);
    }

    public function isSearchable(): bool
    {
        return true;
    }

    protected function createValueFromInput($inputValue): mixed
    {
        // A list of placements, or of hashes: what an editor's form posts, what a migration or an API writes.
        if (\is_array($inputValue)) {
            $placements = [];
            foreach ($inputValue as $entry) {
                if ($entry instanceof Placement) {
                    $placements[] = $entry;
                } else {
                    array_push($placements, ...$this->converter->fromHash([$entry])->placements);
                }
            }

            return new Value(...$placements);
        }

        return $inputValue;
    }

    protected function checkValueStructure(BaseValue $value): void
    {
        // Nothing to check: a Value can only be built with placements (its constructor takes nothing else).
    }

    protected function getSortInfo(SPIValue $value): bool
    {
        return false;
    }

    /**
     * @param list<Item> $items
     *
     * @return array<int, Item> the items of a tree, at any depth, by id
     */
    private static function flatten(array $items): array
    {
        $flat = [];
        foreach ($items as $item) {
            $flat[$item->id] = $item;
            $flat += self::flatten($item->children);
        }

        return $flat;
    }

    /**
     * @param array<int, Item> $items the items of the menu of the placement
     *
     * @return ?string the message, or null when the parent is fine
     */
    private function parentError(Placement $placement, array $items): ?string
    {
        $parentId = $placement->parentId;
        if ($parentId === null || !isset($items[$parentId])) {
            return 'The item %parent% is not in the menu %menu%.';
        }
        if ($placement->id === null) {
            return null;
        }
        if ($parentId === $placement->id) {
            return 'The item cannot be its own parent.';
        }
        // Below the item itself: it would become its own ancestor.
        if (isset($items[$placement->id]) && isset(self::flatten($items[$placement->id]->children)[$parentId])) {
            return 'The item %parent% is below the item: the item would be its own ancestor.';
        }

        return null;
    }
}
