<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Resolver;

use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;

/**
 * The languages and the name of the current siteaccess.
 *
 * @internal
 */
final readonly class SiteAccessResolverContext implements ResolverContext
{
    public function __construct(
        private ConfigResolverInterface $config,
        private SiteAccessServiceInterface $siteAccesses,
        private PermissionResolver $permissions,
    ) {
    }

    public function languages(): array
    {
        /** @var list<string> $languages */
        $languages = array_values((array) $this->config->getParameter('languages'));

        return $languages;
    }

    public function userId(): ?int
    {
        $id = $this->permissions->getCurrentUserReference()->getUserId();

        return $id === (int) $this->config->getParameter('anonymous_user_id') ? null : $id;
    }

    public function cacheTtl(): int
    {
        return max(0, (int) $this->config->getParameter('cache_ttl', 'masilia_ibexa_menus'));
    }

    public function rootLocationId(): ?int
    {
        $root = $this->config->getParameter('content.tree_root.location_id');

        return is_numeric($root) ? (int) $root : null;
    }

    public function siteAccess(): ?string
    {
        return $this->siteAccesses->getCurrent()?->name;
    }
}
