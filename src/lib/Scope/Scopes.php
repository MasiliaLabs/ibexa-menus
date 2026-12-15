<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Scope;

/**
 * What a menu is for. A menu belongs to a **scope**, named as Ibexa names the scopes of its configuration: a siteaccess group (a *site*: the
 * front siteaccesses of its languages, with one root), a single siteaccess, or every site (`null`). The root of the tree it shows is derived
 * from the scope, from the `content.tree_root.location_id` that the siteaccesses already have.
 *
 * The *front* siteaccesses are the ones that show the sites: the siteaccesses of the group `front_group` when the installation has one, else
 * those that are not in the admin group.
 *
 * @internal
 */
interface Scopes
{
    /** @return list<string> the names of the front siteaccesses */
    public function frontSiteaccesses(): array;

    /** Whether `null` (every site), a front siteaccess or a site group of this installation is meant. */
    public function isKnown(?string $scope): bool;

    /** The root of the tree that a scope shows; null for every site, for an unknown scope, and for a group whose siteaccesses have different roots. */
    public function rootOf(?string $scope): ?int;

    /**
     * The scopes that cover a siteaccess, the most specific first: the siteaccess itself, then its sites, then its other groups, then every
     * site (`null`).
     *
     * @return list<string|null>
     */
    public function chainOf(string $siteaccess): array;

    /**
     * The front siteaccesses a scope reaches (every one of them for `null`).
     *
     * @return list<string>
     */
    public function siteaccessesOf(?string $scope): array;

    /**
     * The languages a scope is read in: those of its front siteaccesses (each the list of its `languages`, its own language first and then its
     * fallbacks), once each, in the order they come. Every siteaccess of a site shows its own language, so the languages of a site are those of
     * all its siteaccesses, and those of every site are all of them.
     *
     * @return list<string> the codes ("eng-GB")
     */
    public function languagesOf(?string $scope): array;

    /**
     * The sites whose front siteaccesses all have this root, by name: what a menu that only knows a root belongs to.
     *
     * @return list<string>
     */
    public function sitesOfRoot(int $root): array;

    /**
     * What the admin offers: every site, each site, and under a site that has several siteaccesses each of them.
     *
     * @return list<ScopeChoice>
     */
    public function choices(): array;
}
