<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\FieldType\MenuItem;

use Ibexa\Core\FieldType\Value as BaseValue;
use Masilia\Contracts\IbexaMenus\Value\Placement;
use Stringable;

/**
 * The value of a `menuitem` field: where the content sits in the menus.
 */
final class Value extends BaseValue implements Stringable
{
    /** @var list<Placement> */
    public array $placements;

    public function __construct(Placement ...$placements)
    {
        parent::__construct();
        $this->placements = array_values($placements);
    }

    /** The ids of the items (what GraphQL and the debug views print): a field is a string there. */
    public function __toString(): string
    {
        return implode(', ', array_map(static fn (Placement $placement): string => (string) ($placement->id ?? ''), $this->placements));
    }
}
