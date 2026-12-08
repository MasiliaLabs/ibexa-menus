<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\FieldType\MenuItem;

use Ibexa\Contracts\Core\Persistence\Content\FieldValue;
use Ibexa\Contracts\Core\Persistence\Content\Type\FieldDefinition;
use Ibexa\Core\Persistence\Legacy\Content\FieldValue\Converter;
use Ibexa\Core\Persistence\Legacy\Content\StorageFieldDefinition;
use Ibexa\Core\Persistence\Legacy\Content\StorageFieldValue;

/**
 * How the field is written in `ibexa_content_field`: the hash of the value, as JSON, in `data_text`. It is the format that the menu manager
 * of Novactive used, so that the 400 or so fields of an existing site are read as they are.
 *
 * @internal
 */
final class LegacyConverter implements Converter
{
    public function toStorageValue(FieldValue $value, StorageFieldValue $storageFieldValue): void
    {
        $storageFieldValue->dataText = json_encode($value->data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }

    public function toFieldValue(StorageFieldValue $value, FieldValue $fieldValue): void
    {
        $text = $value->dataText;
        $fieldValue->data = $text !== '' ? json_decode($text, true) : null;
    }

    public function toStorageFieldDefinition(FieldDefinition $fieldDef, StorageFieldDefinition $storageDef): void
    {
    }

    public function toFieldDefinition(StorageFieldDefinition $storageDef, FieldDefinition $fieldDef): void
    {
    }

    public function getIndexColumn(): string
    {
        return 'sort_key_string';
    }
}
