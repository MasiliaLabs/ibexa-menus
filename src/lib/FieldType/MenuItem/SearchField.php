<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\FieldType\MenuItem;

use Ibexa\Contracts\Core\FieldType\Indexable;
use Ibexa\Contracts\Core\Persistence\Content\Field;
use Ibexa\Contracts\Core\Persistence\Content\Type\FieldDefinition;

/**
 * Nothing of the field is searched: where a content sits in the menus is not a property of the content that anyone searches by.
 *
 * @internal
 */
final class SearchField implements Indexable
{
    public function getIndexData(Field $field, FieldDefinition $fieldDefinition): array
    {
        return [];
    }

    public function getIndexDefinition(): array
    {
        return [];
    }

    public function getDefaultMatchField(): ?string
    {
        return null;
    }

    public function getDefaultSortField(): ?string
    {
        return null;
    }
}
