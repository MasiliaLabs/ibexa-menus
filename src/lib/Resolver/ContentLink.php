<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Resolver;

/**
 * Where a content that the visitor may see leads.
 *
 * @internal
 */
final readonly class ContentLink
{
    public function __construct(
        public int $contentId,
        public int $locationId,
        public string $locationRemoteId,
        public string $name,
        public string $uri,
        public string $locationPath = '',
    ) {
    }
}
