<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMenus\Controller;

use Ibexa\Contracts\AdminUi\Controller\Controller;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Masilia\Contracts\IbexaMenus\Exception\MenuNotFound;
use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\IbexaMenus\FieldType\MenuItem\Form\PlacementOptions;
use Masilia\IbexaMenus\Security\MenuAccess;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * The items of one menu for the field `menuitem` of a content form: the widget asks for them when the editor ticks the menu, so that the
 * form does not carry the trees of all the menus of the site. Open to who may see the menu or place pages in it.
 *
 * @internal
 */
#[Route('/api/masilia/menus/{id}/placement', name: self::ROUTE_NAME, requirements: ['id' => '\d+'], methods: ['GET'])]
final class PlacementMenuController extends Controller
{
    public const string ROUTE_NAME = 'masilia.ibexa_menus.api.placement';

    public function __construct(
        private readonly MenuService $menus,
        private readonly PlacementOptions $options,
        private readonly MenuAccess $access,
    ) {
    }

    public function performAccessCheck(): void
    {
        parent::performAccessCheck();
        foreach (['place', 'manage', 'view'] as $function) {
            if ($this->isGranted(new Attribute('masilia_menu', $function))) {
                return;
            }
        }

        throw new AccessDeniedException('The user has no right on the menus.');
    }

    /**
     * `language`: the language of the form (the names of the items are shown in it); `parents`: the ids of the contents the page is, or will
     * be, under (comma separated), for the places where a child page is expected.
     */
    public function __invoke(Request $request, int $id): JsonResponse
    {
        try {
            $menu = $this->menus->loadMenu($id);
        } catch (MenuNotFound $e) {
            return $this->error('not_found', $e->getMessage(), Response::HTTP_NOT_FOUND);
        }
        if (!$this->access->canPlace($menu) && !$this->access->canView($menu)) {
            return $this->error('forbidden', 'You may not see this menu.', Response::HTTP_FORBIDDEN);
        }

        $parents = array_values(array_unique(array_map(intval(...), array_filter(explode(',', $request->query->getString('parents')), static fn (string $part): bool => ctype_digit(trim($part))))));

        return new JsonResponse($this->options->forMenu($menu, $request->query->getString('language'), $parents));
    }

    private function error(string $code, string $message, int $status): JsonResponse
    {
        return new JsonResponse(['error' => ['code' => $code, 'message' => $message], 'problems' => []], $status);
    }
}
