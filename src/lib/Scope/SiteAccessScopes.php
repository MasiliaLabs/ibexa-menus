<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Scope;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\MVC\Symfony\SiteAccess;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;

/**
 * The scopes of the installation, read from the siteaccesses that Ibexa knows (the static ones and those a provider gives at run time).
 *
 * @internal
 */
final class SiteAccessScopes implements Scopes
{
    public const string FRONT_GROUP = 'front_group';

    /** @var array<string, list<string>>|null the groups of each front siteaccess, by siteaccess */
    private ?array $front = null;

    /** @var array<string, ?int> */
    private array $roots = [];

    /** @param string $adminGroup the group of the admin siteaccesses (`%admin_group_name%`): they show no site */
    public function __construct(
        private readonly SiteAccessServiceInterface $siteAccesses,
        private readonly ConfigResolverInterface $config,
        private readonly string $adminGroup,
    ) {
    }

    public function frontSiteaccesses(): array
    {
        return array_keys($this->front());
    }

    public function isKnown(?string $scope): bool
    {
        return $scope === null || isset($this->front()[$scope]) || $this->membersOf($scope) !== [];
    }

    public function rootOf(?string $scope): ?int
    {
        if ($scope === null) {
            return null;
        }
        if (\array_key_exists($scope, $this->roots)) {
            return $this->roots[$scope];
        }

        $roots = [];
        foreach ($this->siteaccessesOf($scope) as $siteaccess) {
            $roots[$siteaccess] = $this->rootOfSiteaccess($siteaccess);
        }
        $distinct = array_unique($roots);

        return $this->roots[$scope] = \count($distinct) === 1 ? reset($distinct) : null;
    }

    public function chainOf(string $siteaccess): array
    {
        $groups = $this->front()[$siteaccess] ?? [];
        // A site (the group of one root) before the groups that gather several sites, whatever the order they were declared in.
        $sites = array_values(array_filter($groups, fn (string $group): bool => $this->rootOf($group) !== null));
        $others = array_values(array_diff($groups, $sites));

        return [$siteaccess, ...$sites, ...$others, null];
    }

    public function siteaccessesOf(?string $scope): array
    {
        if ($scope === null) {
            return $this->frontSiteaccesses();
        }
        if (isset($this->front()[$scope])) {
            return [$scope];
        }

        return $this->membersOf($scope);
    }

    public function languagesOf(?string $scope): array
    {
        $languages = [];
        foreach ($this->siteaccessesOf($scope) as $siteaccess) {
            foreach ($this->languagesOfSiteaccess($siteaccess) as $language) {
                $languages[$language] = $language;
            }
        }

        return array_values($languages);
    }

    public function sitesOfRoot(int $root): array
    {
        $sites = [];
        foreach ($this->groups() as $group) {
            if ($this->rootOf($group) === $root) {
                $sites[] = $group;
            }
        }

        return $sites;
    }

    public function choices(): array
    {
        $choices = [new ScopeChoice(null, ScopeKind::All, null, $this->frontSiteaccesses(), languages: $this->languagesOf(null))];
        foreach ($this->groups() as $group) {
            $root = $this->rootOf($group);
            if ($root === null) {
                continue;
            }
            $members = $this->membersOf($group);
            $choices[] = new ScopeChoice($group, ScopeKind::Site, $root, $members, languages: $this->languagesOf($group));
            if (\count($members) > 1) {
                foreach ($members as $member) {
                    $choices[] = new ScopeChoice($member, ScopeKind::Siteaccess, $root, [$member], $group, $this->languagesOf($member));
                }
            }
        }

        return $choices;
    }

    /** @return list<string> the groups that hold front siteaccesses, by name (the admin group and the group of all the front siteaccesses are not sites) */
    private function groups(): array
    {
        $groups = [];
        foreach ($this->front() as $siteaccessGroups) {
            foreach ($siteaccessGroups as $group) {
                $groups[$group] = $group;
            }
        }
        ksort($groups);

        return array_values($groups);
    }

    /** @return list<string> the front siteaccesses of a group */
    private function membersOf(string $group): array
    {
        $members = [];
        foreach ($this->front() as $siteaccess => $groups) {
            if (\in_array($group, $groups, true)) {
                $members[] = $siteaccess;
            }
        }

        return $members;
    }

    /** @return list<string> the languages of a siteaccess, its own first */
    private function languagesOfSiteaccess(string $siteaccess): array
    {
        $languages = $this->config->getParameter('languages', null, $siteaccess);

        return \is_array($languages) ? array_values(array_filter(array_map(static fn (mixed $language): string => (string) $language, $languages), static fn (string $language): bool => $language !== '')) : [];
    }

    private function rootOfSiteaccess(string $siteaccess): ?int
    {
        $root = $this->config->getParameter('content.tree_root.location_id', null, $siteaccess);

        return \is_int($root) ? $root : (is_numeric($root) ? (int) $root : null);
    }

    /** @return array<string, list<string>> */
    private function front(): array
    {
        if ($this->front !== null) {
            return $this->front;
        }

        $all = [];
        foreach ($this->siteAccesses->getAll() as $siteAccess) {
            $all[$siteAccess->name] = $this->groupNames($siteAccess);
        }

        $hasFrontGroup = false;
        foreach ($all as $groups) {
            $hasFrontGroup = $hasFrontGroup || \in_array(self::FRONT_GROUP, $groups, true);
        }

        $front = [];
        foreach ($all as $name => $groups) {
            if (\in_array($this->adminGroup, $groups, true)) {
                continue;
            }
            if ($hasFrontGroup && !\in_array(self::FRONT_GROUP, $groups, true)) {
                continue;
            }
            $front[$name] = array_values(array_filter($groups, static fn (string $group): bool => $group !== self::FRONT_GROUP));
        }
        ksort($front);

        return $this->front = $front;
    }

    /** @return list<string> */
    private function groupNames(SiteAccess $siteAccess): array
    {
        return array_values(array_map(static fn (mixed $group): string => (string) $group, $siteAccess->groups));
    }
}
