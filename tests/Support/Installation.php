<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Support;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\MVC\Symfony\SiteAccess;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Ibexa\Core\MVC\Symfony\SiteAccessGroup;
use Masilia\IbexaMenus\Scope\SiteAccessScopes;
use OutOfBoundsException;

/**
 * An installation as the tests need it: siteaccesses with their groups and the root of their tree, as Ibexa would give them.
 */
final class Installation
{
    /**
     * The one of the project that these tests are named after: three sites, one of them in three languages, an admin siteaccess and the
     * technical one.
     *
     * @return array<string, array{groups: list<string>, root: int, languages?: list<string>}>
     */
    public static function sample(): array
    {
        return [
            'technical' => ['groups' => ['technical_group'], 'root' => 2],
            'site' => ['groups' => ['front_group', 'site_group'], 'root' => 62, 'languages' => ['eng-GB']],
            'site_fr' => ['groups' => ['front_group', 'site_group'], 'root' => 62, 'languages' => ['fre-FR']],
            'site_ar' => ['groups' => ['front_group', 'site_group'], 'root' => 62, 'languages' => ['ara-MA', 'eng-GB']],
            'mattcch' => ['groups' => ['front_group', 'mattcch_group'], 'root' => 795, 'languages' => ['eng-GB']],
            'africa_integrates' => ['groups' => ['front_group', 'africa_group'], 'root' => 313, 'languages' => ['eng-GB']],
            'admin' => ['groups' => ['admin_group'], 'root' => 2],
        ];
    }

    /** @param array<string, array{groups: list<string>, root: int, languages?: list<string>}> $siteaccesses */
    public static function scopes(?array $siteaccesses = null): SiteAccessScopes
    {
        $siteaccesses ??= self::sample();

        $service = new readonly class(array_map(static fn (string $name, array $data): SiteAccess => new SiteAccess($name, 'default', null, null, array_map(static fn (string $group): SiteAccessGroup => new SiteAccessGroup($group), $data['groups'])), array_keys($siteaccesses), $siteaccesses)) implements SiteAccessServiceInterface {
            /** @param list<SiteAccess> $all */
            public function __construct(private array $all)
            {
            }

            public function exists(string $name): bool
            {
                return \count(array_filter($this->all, static fn (SiteAccess $siteAccess): bool => $siteAccess->name === $name)) > 0;
            }

            public function get(string $name): SiteAccess
            {
                foreach ($this->all as $siteAccess) {
                    if ($siteAccess->name === $name) {
                        return $siteAccess;
                    }
                }

                throw new OutOfBoundsException($name);
            }

            public function getAll(): iterable
            {
                return $this->all;
            }

            public function getCurrent(): ?SiteAccess
            {
                return null;
            }

            public function getSiteAccessesRelation(?SiteAccess $siteAccess = null): array
            {
                return [];
            }
        };

        $config = new readonly class(array_map(static fn (array $data): array => ['root' => $data['root'], 'languages' => $data['languages'] ?? ['eng-GB']], $siteaccesses)) implements ConfigResolverInterface {
            /** @param array<string, array{root: int, languages: list<string>}> $settings */
            public function __construct(private array $settings)
            {
            }

            public function getParameter(string $paramName, ?string $namespace = null, ?string $scope = null): mixed
            {
                return match ($paramName) {
                    'content.tree_root.location_id' => $this->settings[$scope ?? '']['root'] ?? null,
                    'languages' => $this->settings[$scope ?? '']['languages'] ?? null,
                    default => null,
                };
            }

            public function hasParameter(string $paramName, ?string $namespace = null, ?string $scope = null): bool
            {
                return \in_array($paramName, ['content.tree_root.location_id', 'languages'], true) && isset($this->settings[$scope ?? '']);
            }

            public function setDefaultNamespace(string $defaultNamespace): void
            {
            }

            public function getDefaultNamespace(): string
            {
                return 'ibexa.site_access.config';
            }
        };

        return new SiteAccessScopes($service, $config, 'admin_group');
    }
}
