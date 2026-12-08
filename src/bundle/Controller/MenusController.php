<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMenus\Controller;

use Ibexa\Contracts\AdminUi\Controller\Controller;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Masilia\Contracts\IbexaMenus\Exception\MenuNotFound;
use Masilia\Contracts\IbexaMenus\MenuService;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The pages of the menus in the admin: the list, and the editor of one menu. Both are the shell of a React application, which reads and
 * writes through the JSON API (see MenusApiController). Seen with masilia_menu/view; what the application changes needs masilia_menu/manage.
 *
 * @internal
 */
final class MenusController extends Controller
{
    public function __construct(private readonly MenuService $menus)
    {
    }

    public function performAccessCheck(): void
    {
        parent::performAccessCheck();
        $this->denyAccessUnlessGranted(new Attribute('masilia_menu', 'view'));
    }

    #[Route('/menus', name: 'masilia.ibexa_menus.list', methods: ['GET'])]
    public function list(): Response
    {
        return $this->render('@ibexadesign/menus/page.html.twig', ['menu' => null]);
    }

    #[Route('/menus/{id}', name: 'masilia.ibexa_menus.edit', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function edit(int $id): Response
    {
        try {
            $menu = $this->menus->loadMenu($id);
        } catch (MenuNotFound $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        return $this->render('@ibexadesign/menus/page.html.twig', ['menu' => $menu]);
    }
}
