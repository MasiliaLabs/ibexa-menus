<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMenus\Value;

/** What it takes to create or rename a menu. */
final readonly class MenuDraft
{
    /**
     * @param ?string $remoteId       a stable identity to import under; null: one is made up
     * @param ?int    $rootLocationId the root of a menu that has no scope (the way the menus were attached to a site before the scopes); it is
     *                                ignored when there is a scope, whose root is the one the siteaccesses of the scope have
     * @param ?string $scope          what the menu is for: the name of a site (a siteaccess group) or of one of its siteaccesses; null with no
     *                                root: every site
     */
    public function __construct(
        public string $name,
        public ?string $type = null,
        public ?int $rootLocationId = null,
        public ?string $remoteId = null,
        public ?string $scope = null,
    ) {
    }
}
