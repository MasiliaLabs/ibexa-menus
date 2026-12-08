<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Api;

/**
 * One location of the content tree of the menu editor. A page can be put in a menu when its content type has a `menuitem` field
 * (`eligible`); a container is listed so that one can walk down to the pages below it. `hidden`: the content is hidden, or its location
 * is hidden or invisible.
 *
 * @internal
 */
final readonly class ContentTreeNode
{
    public function __construct(
        public int $locationId,
        public int $contentId,
        public string $name,
        public string $contentTypeIdentifier,
        public bool $isContainer,
        public bool $eligible,
        public bool $hidden,
    ) {
    }
}
