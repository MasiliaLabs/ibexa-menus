<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\FieldType\MenuItem\Form;

/**
 * A location under which the content is (or is going to be): where it is in the tree, and the content of that location.
 *
 * @internal
 */
final readonly class ParentLocation
{
    /** @param list<int> $path the ids of the locations from the root of the tree to this one, itself last */
    public function __construct(
        public int $id,
        public array $path,
        public int $contentId,
    ) {
    }
}
