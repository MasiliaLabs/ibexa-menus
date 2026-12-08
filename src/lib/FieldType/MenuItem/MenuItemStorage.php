<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\FieldType\MenuItem;

use Ibexa\Contracts\Core\FieldType\GatewayBasedStorage;
use Ibexa\Contracts\Core\Persistence\Content\Field;
use Ibexa\Contracts\Core\Persistence\Content\VersionInfo;
use Masilia\IbexaMenus\FieldType\MenuItem\Gateway\NullGateway;

/**
 * The storage handler of the field: it stores nothing outside the field row.
 *
 * @extends GatewayBasedStorage<NullGateway>
 *
 * @internal
 */
final class MenuItemStorage extends GatewayBasedStorage
{
    /** @param array<string, mixed> $context */
    public function storeFieldData(VersionInfo $versionInfo, Field $field, array $context = []): ?bool
    {
        return false;
    }

    /** @param array<string, mixed> $context */
    public function getFieldData(VersionInfo $versionInfo, Field $field, array $context = []): void
    {
    }

    /**
     * @param array<mixed>         $fieldIds
     * @param array<string, mixed> $context
     */
    public function deleteFieldData(VersionInfo $versionInfo, array $fieldIds, array $context = []): bool
    {
        return true;
    }

    public function hasFieldData(): bool
    {
        return false;
    }

    /** @param array<string, mixed> $context */
    public function getIndexData(VersionInfo $versionInfo, Field $field, array $context): bool
    {
        return false;
    }

    /** @param array<string, mixed> $context */
    public function copyLegacyField(VersionInfo $versionInfo, Field $field, Field $originalField, array $context = []): ?bool
    {
        return false;
    }
}
