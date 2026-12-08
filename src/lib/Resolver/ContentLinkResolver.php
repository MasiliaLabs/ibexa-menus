<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Resolver;

/**
 * What the content items of a menu lead to, for the current visitor.
 *
 * @internal
 */
interface ContentLinkResolver
{
    /**
     * @param list<int>    $contentIds
     * @param list<string> $languages  the languages of the siteaccess, by priority
     *
     * @return array<int, ContentLink> by content id; a content that the visitor may not see (hidden, invisible, not published, in the
     *                                 trash, not readable, gone) is not in it
     */
    public function find(array $contentIds, array $languages, ?string $siteAccess): array;
}
