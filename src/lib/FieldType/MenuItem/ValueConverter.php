<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\FieldType\MenuItem;

use Masilia\Contracts\IbexaMenus\Value\Placement;

/**
 * The value of the field and its hash, the form in which it is stored and exchanged.
 *
 * The hash is a list of `{id, menuId, parentId, position, moved}`. The hash that the menu manager of Novactive wrote (with the name, the
 * url, the target, the options and the class of the item) is read as well: only what a placement is made of is kept of it, and a parent
 * that was "root", "auto" or empty is no parent.
 *
 * @internal
 */
final class ValueConverter
{
    /** @return list<array{id: ?int, menuId: int, parentId: ?int, position: int, moved: bool}> */
    public function toHash(Value $value): array
    {
        return array_map(static fn (Placement $placement): array => [
            'id' => $placement->id,
            'menuId' => $placement->menuId,
            'parentId' => $placement->parentId,
            'position' => $placement->position,
            'moved' => $placement->moved,
        ], $value->placements);
    }

    public function fromHash(mixed $hash): Value
    {
        if (!\is_array($hash)) {
            return new Value();
        }

        $placements = [];
        foreach ($hash as $entry) {
            $placement = \is_array($entry) ? $this->placement($entry) : null;
            if ($placement instanceof Placement) {
                $placements[] = $placement;
            }
        }

        return new Value(...$placements);
    }

    /** @param array<array-key, mixed> $entry */
    private function placement(array $entry): ?Placement
    {
        $menuId = self::positiveInt($entry['menuId'] ?? null);
        if ($menuId === null) {
            return null;
        }

        return new Placement(
            self::positiveInt($entry['id'] ?? null),
            $menuId,
            self::positiveInt($entry['parentId'] ?? null),
            max(0, (int) (is_numeric($entry['position'] ?? null) ? $entry['position'] : 0)),
            ($entry['moved'] ?? false) === true,
        );
    }

    /** "12" and 12 are 12; anything else ("root", "auto", "", null, 0, -3, 1.5) is no id. */
    private static function positiveInt(mixed $value): ?int
    {
        if (\is_int($value)) {
            return $value > 0 ? $value : null;
        }

        return \is_string($value) && ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }
}
