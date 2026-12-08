<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMenus\Controller;

use Ibexa\Contracts\AdminUi\Controller\Controller;
use Ibexa\Contracts\Core\Repository\LanguageService;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use JsonException;
use Masilia\Contracts\IbexaMenus\Exception\DuplicateMenu;
use Masilia\Contracts\IbexaMenus\Exception\InvalidMenu;
use Masilia\Contracts\IbexaMenus\Exception\MenuNotFound;
use Masilia\Contracts\IbexaMenus\Exception\VersionConflict;
use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\Contracts\IbexaMenus\Value\Menu;
use Masilia\Contracts\IbexaMenus\Value\MenuTree;
use Masilia\Contracts\IbexaMenus\Value\Problem;
use Masilia\IbexaMenus\Api\ContentSummaries;
use Masilia\IbexaMenus\Api\LocationSummary;
use Masilia\IbexaMenus\Api\TreeMapper;
use Masilia\IbexaMenus\Language\Languages;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What the scripts of the menus page ask for, as JSON: the list of the menus, a menu with its tree, and the writes (create, save the
 * tree, delete). Seen with masilia_menu/view, changed with masilia_menu/manage. A write carries the CSRF token of the page in the
 * X-CSRF-Token header (see CsrfTokenSubscriber). The answers to a refused write are an `error` and the `problems` with their paths.
 *
 * @internal
 */
#[Route('/api/masilia/menus')]
final class MenusApiController extends Controller
{
    public const string ROUTE_PREFIX = 'masilia.ibexa_menus.api.';

    public function __construct(
        private readonly MenuService $menus,
        private readonly TreeMapper $mapper,
        private readonly ContentSummaries $contents,
        private readonly Languages $languages,
        private readonly LanguageService $languageService,
        private readonly ConfigResolverInterface $config,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function performAccessCheck(): void
    {
        parent::performAccessCheck();
        $this->denyAccessUnlessGranted(new Attribute('masilia_menu', 'view'));
    }

    #[Route('', name: self::ROUTE_PREFIX.'list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $menus = $this->menus->listMenus();

        $configured = (array) $this->config->getParameter('menu_types', 'masilia_ibexa_menus');
        $labels = [];
        foreach ($configured as $type => $label) {
            $labels[(string) $type] = \is_string($label) ? $label : (string) $type;
        }
        // A menu of a type that nobody configured is still editable: the type is its own label.
        foreach ($menus as $menu) {
            if ($menu->type !== null && !isset($labels[$menu->type])) {
                $labels[$menu->type] = $menu->type;
            }
        }
        $types = [];
        foreach ($labels as $type => $label) {
            $types[] = ['id' => $type, 'label' => $this->translator->trans($label, [], 'masilia_ibexa_menus')];
        }

        $roots = $this->contents->locations(array_values(array_filter(array_map(static fn (Menu $menu): ?int => $menu->rootLocationId, $menus), static fn (?int $id): bool => $id !== null)));

        return new JsonResponse([
            'menus' => array_map(fn (Menu $menu): array => $this->mapper->menu($menu, $menu->rootLocationId === null ? null : ($roots[$menu->rootLocationId] ?? null)), $menus),
            'types' => $types,
            'languages' => $this->editorLanguages(),
            'canManage' => $this->isGranted(new Attribute('masilia_menu', 'manage')),
        ]);
    }

    #[Route('/{id}', name: self::ROUTE_PREFIX.'load', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function load(int $id): JsonResponse
    {
        try {
            return new JsonResponse($this->treeResponse($id));
        } catch (MenuNotFound $e) {
            return $this->notFound($e);
        }
    }

    #[Route('', name: self::ROUTE_PREFIX.'create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(new Attribute('masilia_menu', 'manage'));
        $body = $this->body($request);
        if (!\is_array($body)) {
            return $this->error('invalid_json', 'The body must be a JSON object.', Response::HTTP_BAD_REQUEST);
        }

        try {
            $menu = $this->menus->createMenu($this->mapper->header($body));
        } catch (InvalidMenu $e) {
            return $this->invalid('invalid_menu', $e);
        } catch (DuplicateMenu $e) {
            return $this->duplicate($e);
        }

        return new JsonResponse(['menu' => $this->mapper->menu($menu, $this->rootOf($menu))], Response::HTTP_CREATED);
    }

    #[Route('/{id}', name: self::ROUTE_PREFIX.'save', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function save(Request $request, int $id): JsonResponse
    {
        $this->denyAccessUnlessGranted(new Attribute('masilia_menu', 'manage'));
        $body = $this->body($request);
        if (!\is_array($body) || !\is_string($body['version'] ?? null) || $body['version'] === '') {
            return $this->error('invalid_json', 'The body must be a JSON object with the "version" that the menu was read with.', Response::HTTP_BAD_REQUEST);
        }

        try {
            $header = \array_key_exists('menu', $body) ? $this->mapper->header($body['menu']) : null;
            $result = $this->menus->saveTree($id, $this->mapper->drafts($body['items'] ?? null), $body['version'], $header);
        } catch (MenuNotFound $e) {
            return $this->notFound($e);
        } catch (VersionConflict $e) {
            return $this->error('version_conflict', $e->getMessage(), Response::HTTP_CONFLICT);
        } catch (DuplicateMenu $e) {
            return $this->duplicate($e);
        } catch (InvalidMenu $e) {
            return $this->invalid('invalid_tree', $e);
        }

        return new JsonResponse($this->treeToArray($result->tree) + ['idMap' => (object) $result->idMap]);
    }

    #[Route('/{id}', name: self::ROUTE_PREFIX.'delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(int $id): Response
    {
        $this->denyAccessUnlessGranted(new Attribute('masilia_menu', 'manage'));
        try {
            $this->menus->deleteMenu($id);
        } catch (MenuNotFound $e) {
            return $this->notFound($e);
        }

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /** @return array<string, mixed> */
    private function treeResponse(int $id): array
    {
        return $this->treeToArray($this->menus->loadTree($id));
    }

    /** @return array<string, mixed> */
    private function treeToArray(MenuTree $tree): array
    {
        $contents = $this->contents->find(TreeMapper::contentIds($tree->items));

        return $this->mapper->tree($tree, $this->languages->codes(), $contents, $this->rootOf($tree->menu));
    }

    private function rootOf(Menu $menu): ?LocationSummary
    {
        return $menu->rootLocationId === null ? null : ($this->contents->locations([$menu->rootLocationId])[$menu->rootLocationId] ?? null);
    }

    /** @return list<array{code: string, name: string}> */
    private function editorLanguages(): array
    {
        $enabled = $this->languages->codes();
        $names = [];
        foreach ($this->languageService->loadLanguages() as $language) {
            $names[$language->languageCode] = $language->name;
        }

        return array_map(static fn (string $code): array => ['code' => $code, 'name' => $names[$code] ?? $code], $enabled);
    }

    private function body(Request $request): mixed
    {
        try {
            return json_decode($request->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
    }

    /** The type and root are the field at fault: a 409 without a problem is a version conflict, with one it is this. */
    private function duplicate(DuplicateMenu $e): JsonResponse
    {
        return $this->error('duplicate_menu', $e->getMessage(), Response::HTTP_CONFLICT, [['path' => 'menu.type', 'message' => $e->getMessage()]]);
    }

    private function notFound(MenuNotFound $e): JsonResponse
    {
        return $this->error('not_found', $e->getMessage(), Response::HTTP_NOT_FOUND);
    }

    private function invalid(string $code, InvalidMenu $e): JsonResponse
    {
        return $this->error(
            $code,
            'The menu cannot be saved as it is.',
            Response::HTTP_UNPROCESSABLE_ENTITY,
            array_map(static fn (Problem $problem): array => ['path' => $problem->path, 'message' => $problem->message], $e->problems),
        );
    }

    /** @param list<array{path: string, message: string}> $problems */
    private function error(string $code, string $message, int $status, array $problems = []): JsonResponse
    {
        return new JsonResponse(['error' => ['code' => $code, 'message' => $message], 'problems' => $problems], $status);
    }
}
