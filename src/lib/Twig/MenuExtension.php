<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Twig;

use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Exceptions\UnauthorizedException;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Ibexa\Core\MVC\Symfony\View\LocationValueView;
use Knp\Menu\ItemInterface;
use Masilia\Contracts\IbexaMenus\MenuResolver;
use Masilia\IbexaMenus\Knp\KnpMenuFactory;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `masilia_menu('main')` in a template: the menu of that type for the site of the request (or for the root that is given), or null. The item
 * of the page that is shown is `current`, and the items on the way to it have the extra `inTrail` (see KnpMenuFactory); nothing of it is
 * cached, the cached menu is the same for every page.
 *
 * @internal
 */
final class MenuExtension extends AbstractExtension
{
    public function __construct(
        private readonly MenuResolver $resolver,
        private readonly KnpMenuFactory $factory,
        private readonly LocationService $locations,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('masilia_menu', $this->menu(...), ['needs_context' => true])];
    }

    /**
     * @param array<string, mixed> $context
     * @param Location|int|null    $current the page that is shown (a location, or its id); without it, the location of the current view
     */
    public function menu(array $context, string $type, ?int $rootLocationId = null, Location|int|null $current = null): ?ItemInterface
    {
        // Without a root: the menu of the current siteaccess, the most specific that there is (the siteaccess, its site, every site).
        $menu = $rootLocationId === null ? $this->resolver->resolveCurrent($type) : $this->resolver->resolve($type, $rootLocationId);

        return $menu === null ? null : $this->factory->create($menu, $this->pathOf($current ?? $this->shown($context)));
    }

    /**
     * The location of the view of the request, when the page is the view of a location.
     *
     * @param array<string, mixed> $context
     */
    private function shown(array $context): ?Location
    {
        $app = $context['app'] ?? null;
        $request = \is_object($app) && method_exists($app, 'getRequest') ? $app->getRequest() : null;
        $view = \is_object($request) && property_exists($request, 'attributes') && \is_object($request->attributes) && method_exists($request->attributes, 'get') ? $request->attributes->get('view') : null;

        return $view instanceof LocationValueView ? $view->getLocation() : null;
    }

    /** @return list<int> the ids of the locations from the root down to the page; none when there is no page, or it cannot be read */
    private function pathOf(Location|int|null $page): array
    {
        if (\is_int($page)) {
            try {
                $page = $this->locations->loadLocation($page);
            } catch (NotFoundException|UnauthorizedException) {
                return [];
            }
        }
        if (!$page instanceof Location) {
            return [];
        }

        return array_values(array_map(intval(...), array_filter(explode('/', $page->pathString), static fn (string $part): bool => $part !== '')));
    }
}
