<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMenus\Controller;

use Ibexa\Contracts\AdminUi\Controller\Controller;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Exceptions\UnauthorizedException;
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
 * The content tree of the menu editor, one location at a time: the pages that can go in a menu (and the containers above them), each
 * marked when the menu already has it. Seen with masilia_menu/view; the content the user cannot read is not listed.
 *
 * @internal
 */
#[Route('/api/masilia/menus/content-tree', name: self::ROUTE_PREFIX.'content_tree', methods: ['GET'])]
final class ContentTreeController extends Controller
{
    public const string ROUTE_PREFIX = 'masilia.ibexa_menus.api.';
    public const int DEFAULT_LIMIT = 50;
    public const int MAX_LIMIT = 200;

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

    /**
     * `menu_id`: the menu being edited (where its tree starts, and which pages it has); `location_id`: the location to open (the start of
     * the tree when left out); `offset` and `limit`: the window on its children.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $menuId = $request->query->has('menu_id') ? $request->query->getInt('menu_id') : null;
        $offset = max(0, $request->query->getInt('offset'));
        $limit = min(self::MAX_LIMIT, max(1, $request->query->getInt('limit', self::DEFAULT_LIMIT)));

        try {
            $menu = $menuId === null ? null : $this->menus->loadMenu($menuId);
            if ($menu !== null && !$this->access->canView($menu)) {
                return $this->error('forbidden', 'You may not see this menu.', Response::HTTP_FORBIDDEN);
            }
            $locationId = $request->query->has('location_id') ? $request->query->getInt('location_id') : $this->tree->startLocation($menu?->rootLocationId);
            $page = $this->tree->page($locationId, $offset, $limit);
        } catch (MenuNotFound|NotFoundException $e) {
            return $this->error('not_found', $e->getMessage(), Response::HTTP_NOT_FOUND);
        } catch (UnauthorizedException $e) {
            return $this->error('forbidden', $e->getMessage(), Response::HTTP_FORBIDDEN);
        }

        $present = $menu === null ? [] : array_flip($this->inMenu->inMenu($menu->id, array_map(static fn (ContentTreeNode $node): int => $node->contentId, $page->children)));

        return new JsonResponse([
            'location' => self::node($page->location, false),
            'children' => array_map(static fn (ContentTreeNode $node): array => self::node($node, isset($present[$node->contentId])), $page->children),
            'total' => $page->total,
            'offset' => $page->offset,
            'hasMore' => $page->hasMore(),
            'nextOffset' => $page->offset + $page->scanned,
        ]);
    }

    /** @return array<string, mixed> */
    public static function node(ContentTreeNode $node, bool $inMenu): array
    {
        return [
            'locationId' => $node->locationId,
            'contentId' => $node->contentId,
            'name' => $node->name,
            'contentTypeIdentifier' => $node->contentTypeIdentifier,
            'isContainer' => $node->isContainer,
            'eligible' => $node->eligible,
            'hidden' => $node->hidden,
            'inMenu' => $inMenu,
        ];
    }

    private function error(string $code, string $message, int $status): JsonResponse
    {
        return new JsonResponse(['error' => ['code' => $code, 'message' => $message], 'problems' => []], $status);
    }
}
