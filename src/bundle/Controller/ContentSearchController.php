<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMenus\Controller;

use Ibexa\Contracts\AdminUi\Controller\Controller;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Masilia\Contracts\IbexaMenus\Exception\MenuNotFound;
use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\IbexaMenus\Api\ContentTree;
use Masilia\IbexaMenus\Api\ContentTreeNode;
use Masilia\IbexaMenus\Api\MenuContents;
use Masilia\IbexaMenus\Security\MenuAccess;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Search in the content of the menu editor: the pages of the site of the menu (that can go in a menu) whose name has the text in it, as
 * rows to drag into the menu like the ones of the tree. Seen with masilia_menu/view; only what the user may read is found.
 *
 * @internal
 */
#[Route('/api/masilia/menus/content-tree/search', name: self::ROUTE_NAME, methods: ['GET'])]
final class ContentSearchController extends Controller
{
    public const string ROUTE_NAME = 'masilia.ibexa_menus.api.content_search';
    public const int LIMIT = 20;
    public const int MIN_LENGTH = 2;

    public function __construct(
        private readonly ContentTree $tree,
        private readonly MenuContents $inMenu,
        private readonly MenuService $menus,
        private readonly MenuAccess $access,
    ) {
    }

    public function performAccessCheck(): void
    {
        parent::performAccessCheck();
        $this->denyAccessUnlessGranted(new Attribute('masilia_menu', 'view'));
    }

    /** `menu_id`: the menu being edited (where the search starts, and which pages it has); `q`: the text to find in the names. */
    public function __invoke(Request $request): JsonResponse
    {
        $menuId = $request->query->has('menu_id') ? $request->query->getInt('menu_id') : null;
        $text = trim($request->query->getString('q'));
        if (mb_strlen($text) < self::MIN_LENGTH) {
            return new JsonResponse(['results' => []]);
        }

        try {
            $menu = $menuId === null ? null : $this->menus->loadMenu($menuId);
            if ($menu !== null && !$this->access->canView($menu)) {
                return $this->error('forbidden', 'You may not see this menu.', Response::HTTP_FORBIDDEN);
            }
            $nodes = $this->tree->search($this->tree->startLocation($menu?->rootLocationId), $text, self::LIMIT);
        } catch (MenuNotFound|NotFoundException $e) {
            return $this->error('not_found', $e->getMessage(), Response::HTTP_NOT_FOUND);
        }

        $present = $menu === null ? [] : array_flip($this->inMenu->inMenu($menu->id, array_map(static fn (ContentTreeNode $node): int => $node->contentId, $nodes)));

        return new JsonResponse(['results' => array_map(static fn (ContentTreeNode $node): array => ContentTreeController::node($node, isset($present[$node->contentId])), $nodes)]);
    }

    private function error(string $code, string $message, int $status): JsonResponse
    {
        return new JsonResponse(['error' => ['code' => $code, 'message' => $message], 'problems' => []], $status);
    }
}
