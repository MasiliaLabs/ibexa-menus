<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Scope;

/**
 * One thing a menu can be for, as the admin offers it.
 *
 * @internal
 */
final readonly class ScopeChoice
{
    /**
     * @param string|null  $id           the scope as it is stored: null for every site, else the name of a siteaccess group or of a siteaccess
     * @param int|null     $root         the root location of the tree it shows (null for every site)
     * @param list<string> $siteaccesses the front siteaccesses it reaches
     * @param string|null  $site         for a siteaccess: the site (group) it belongs to
     * @param list<string> $languages    the languages its siteaccesses show, once each (the languages that a menu for this scope is written in)
     */
    public function __construct(
        public ?string $id,
        public ScopeKind $kind,
        public ?int $root,
        public array $siteaccesses,
        public ?string $site = null,
        public array $languages = [],
    ) {
    }
}
