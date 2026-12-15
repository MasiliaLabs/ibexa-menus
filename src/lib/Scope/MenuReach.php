<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Scope;

use Masilia\Contracts\IbexaMenus\Value\LocalizedText;

/**
 * Where a menu is shown: the front siteaccesses of its scope, and, for what a siteaccess reads, its own `languages` (its language, then its
 * fallbacks) as the only fallback there is. A menu of before the scopes (a root, no scope) is shown by the siteaccesses of the sites that have
 * its root.
 *
 * @internal
 */
final readonly class MenuReach
{
    public function __construct(private Scopes $scopes)
    {
    }

    /** @return list<string> the front siteaccesses that show the menu */
    public function siteaccesses(?string $scope, ?int $root = null): array
    {
        if ($scope !== null) {
            return $this->scopes->siteaccessesOf($scope);
        }
        if ($root === null) {
            return $this->scopes->frontSiteaccesses();
        }

        $siteaccesses = [];
        foreach ($this->scopes->sitesOfRoot($root) as $site) {
            foreach ($this->scopes->siteaccessesOf($site) as $siteaccess) {
                $siteaccesses[$siteaccess] = $siteaccess;
            }
        }

        return array_values($siteaccesses);
    }

    /** @return list<string> the codes a siteaccess reads a text in, its own language first */
    public function languagesOf(string $siteaccess): array
    {
        return $this->scopes->languagesOf($siteaccess);
    }

    /**
     * The siteaccesses of the menu that have nothing to read in this text: an item that is a link or a group is not shown there, as it has no
     * name in any language of the siteaccess. (A text meant for every language is read by all of them.)
     *
     * @return list<string>
     */
    public function withoutText(LocalizedText $text, ?string $scope, ?int $root = null): array
    {
        $without = [];
        foreach ($this->siteaccesses($scope, $root) as $siteaccess) {
            $read = $text->resolve($this->languagesOf($siteaccess));
            if ($read === null || $read === '') {
                $without[] = $siteaccess;
            }
        }

        return $without;
    }
}
