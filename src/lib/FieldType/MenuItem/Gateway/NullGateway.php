<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\FieldType\MenuItem\Gateway;

use Ibexa\Contracts\Core\FieldType\StorageGatewayInterface;

/**
 * The field keeps nothing of its own outside the content: its value is in the field row, and the items of the menus are written when the
 * content is published (see the synchronizer), not when the field is stored.
 *
 * @internal
 */
final class NullGateway implements StorageGatewayInterface
{
}
