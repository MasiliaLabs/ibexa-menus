<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Api;

/**
 * What the editor of a menu shows of the content of an item.
 *
 * @internal
 */
final readonly class ContentSummary
{
    public function __construct(
        public int $id,
        public ?string $name,
        public ?int $locationId,
        public bool $available,
        public bool $hidden,
    ) {
    }

    /** A content that is gone, or that the user may not read. */
    public static function unavailable(int $id): self
    {
        return new self($id, null, null, false, false);
    }
}
