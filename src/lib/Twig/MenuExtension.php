<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Twig;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Knp\Menu\ItemInterface;
use Masilia\Contracts\IbexaMenus\MenuResolver;
use Masilia\IbexaMenus\Knp\KnpMenuFactory;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `masilia_menu('main')` in a template: the menu of that type for the site of the request (or for the root that is given), or null.
 *
 * @internal
 */
final class MenuExtension extends AbstractExtension
{
    public function __construct(
        private readonly MenuResolver $resolver,
        private readonly KnpMenuFactory $factory,
        private readonly ConfigResolverInterface $config,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('masilia_menu', $this->menu(...))];
    }

    public function menu(string $type, ?int $rootLocationId = null): ?ItemInterface
    {
        $root = $rootLocationId ?? (int) $this->config->getParameter('content.tree_root.location_id');
        $menu = $this->resolver->resolve($type, $root);

        return $menu === null ? null : $this->factory->create($menu);
    }
}
