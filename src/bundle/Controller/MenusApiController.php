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
use Masilia\Contracts\IbexaMenus\Value\MenuDraft;
use Masilia\Contracts\IbexaMenus\Value\MenuTree;
use Masilia\Contracts\IbexaMenus\Value\Problem;
use Masilia\IbexaMenus\Api\ContentSummaries;
use Masilia\IbexaMenus\Api\LocationSummary;
use Masilia\IbexaMenus\Api\TreeMapper;
use Masilia\IbexaMenus\Exchange\MenuExporter;
use Masilia\IbexaMenus\History\MenuHistory;
use Masilia\IbexaMenus\History\RevisionInfo;
use Masilia\IbexaMenus\History\RevisionNotFound;
use Masilia\IbexaMenus\Language\Languages;
use Masilia\IbexaMenus\Language\MenuLanguages;
use Masilia\IbexaMenus\Scope\ScopeChoice;
use Masilia\IbexaMenus\Scope\Scopes;
use Masilia\IbexaMenus\Security\MenuAccess;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What the scripts of the menus page ask for, as JSON: the list of the menus, a menu with its tree, and the writes (create, save the
 * tree, delete). Seen with masilia_menu/view, changed with masilia_menu/manage; both can be limited to siteaccesses, so each menu is
 * checked (see MenuAccess): the list holds the menus the user may see, and a menu they may not change is refused with a 403. A write carries the CSRF token of the page in the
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
        private readonly Scopes $scopes,
        private readonly MenuAccess $access,
        private readonly MenuHistory $history,
        private readonly MenuExporter $exporter,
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
        $menus = array_values(array_filter($this->menus->listMenus(), $this->access->canView(...)));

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

        $choices = $this->scopes->choices();
        $roots = $this->contents->locations(array_values(array_unique(array_filter(
            [...array_map(static fn (Menu $menu): ?int => $menu->rootLocationId, $menus), ...array_map(static fn (ScopeChoice $choice): ?int => $choice->root, $choices)],
            static fn (?int $id): bool => $id !== null,
        ))));

        return new JsonResponse([
            'menus' => array_map(fn (Menu $menu): array => $this->menuArray($menu, $menu->rootLocationId === null ? null : ($roots[$menu->rootLocationId] ?? null)), $menus),
            'scopes' => array_map(fn (ScopeChoice $choice): array => [
                'id' => $choice->id,
                'canCreate' => $this->access->canCreate($choice->id),
                'kind' => $choice->kind->value,
                'site' => $choice->site,
                'siteaccesses' => $choice->siteaccesses,
                'languages' => $this->languageOptions($this->menuLanguages()->forScope($choice->id)),
                'root' => $choice->root === null || !isset($roots[$choice->root]) ? null : ['id' => $roots[$choice->root]->id, 'name' => $roots[$choice->root]->name],
            ], $choices),
            'types' => $types,
            'languages' => $this->editorLanguages(),
            // What each front siteaccess reads a text in (its own language, then its fallbacks): the editor says which items a siteaccess would not show.
            'chains' => (object) array_combine($this->scopes->frontSiteaccesses(), array_map($this->scopes->languagesOf(...), $this->scopes->frontSiteaccesses())),
            'canManage' => $this->access->mayManage(),
        ]);
    }

    #[Route('/{id}', name: self::ROUTE_PREFIX.'load', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function load(int $id): JsonResponse
    {
        try {
            $tree = $this->menus->loadTree($id);
        } catch (MenuNotFound $e) {
            return $this->notFound($e);
        }

        return $this->access->canView($tree->menu) ? new JsonResponse($this->treeToArray($tree)) : $this->forbidden();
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
            $draft = $this->mapper->header($body);
            if (!$this->mayPlaceMenuFor($draft)) {
                return $this->forbidden();
            }
            $menu = $this->menus->createMenu($draft);
        } catch (InvalidMenu $e) {
            return $this->invalid('invalid_menu', $e);
        } catch (DuplicateMenu $e) {
            return $this->duplicate($e);
        }

        return new JsonResponse(['menu' => $this->menuArray($menu, $this->rootOf($menu))], Response::HTTP_CREATED);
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
            $current = $this->menus->loadMenu($id);
            if (!$this->access->canManage($current)) {
                return $this->forbidden();
            }
            $header = \array_key_exists('menu', $body) ? $this->mapper->header($body['menu']) : null;
            // A menu given to another scope is a menu made for it: the user needs the right there too.
            if ($header !== null && !$this->sameScope($current, $header) && !$this->mayPlaceMenuFor($header)) {
                return $this->forbidden();
            }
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
            if (!$this->access->canManage($this->menus->loadMenu($id))) {
                return $this->forbidden();
            }
            $this->menus->deleteMenu($id);
        } catch (MenuNotFound $e) {
            return $this->notFound($e);
        }

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /** The menu as a file for another environment (the document of `masilia:menus:export`, `masilia-menus/1`), whose import stays on the console. */
    #[Route('/{id}/export', name: self::ROUTE_PREFIX.'export', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function export(int $id): Response
    {
        try {
            $menu = $this->menus->loadMenu($id);
            if (!$this->access->canView($menu)) {
                return $this->forbidden();
            }
            $document = $this->exporter->export([$id])->document;
        } catch (MenuNotFound $e) {
            return $this->notFound($e);
        }

        $response = new JsonResponse($document, Response::HTTP_OK, [], false);
        $response->setEncodingOptions(\JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
        $name = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($menu->type ?? $menu->name)), '-');
        $response->headers->set('Content-Disposition', 'attachment; filename="menu-'.($name === '' ? (string) $id : $name).'-'.$id.'.json"');

        return $response;
    }

    /** What was saved in the menu, newest first: who, when, and what changed (what the History panel of the editor lists). */
    #[Route('/{id}/revisions', name: self::ROUTE_PREFIX.'revisions', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function revisions(int $id): JsonResponse
    {
        try {
            if (!$this->access->canView($this->menus->loadMenu($id))) {
                return $this->forbidden();
            }
            $revisions = $this->history->revisions($id);
        } catch (MenuNotFound $e) {
            return $this->notFound($e);
        }

        return new JsonResponse(['revisions' => array_map(static fn (RevisionInfo $revision): array => [
            'id' => $revision->id,
            'createdAt' => $revision->createdAt->format(\DATE_ATOM),
            'userId' => $revision->userId,
            'userName' => $revision->userName,
            'summary' => $revision->summary,
            'baseline' => $revision->baseline,
            'current' => $revision->current,
        ], $revisions)]);
    }

    /** Puts the items of an earlier revision back, as a save over the `version` that the editor read (the settings of the menu stay as they are). */
    #[Route('/{id}/revisions/{revision}/restore', name: self::ROUTE_PREFIX.'restore', requirements: ['id' => '\d+', 'revision' => '\d+'], methods: ['POST'])]
    public function restore(Request $request, int $id, int $revision): JsonResponse
    {
        $this->denyAccessUnlessGranted(new Attribute('masilia_menu', 'manage'));
        $body = $this->body($request);
        if (!\is_array($body) || !\is_string($body['version'] ?? null) || $body['version'] === '') {
            return $this->error('invalid_json', 'The body must be a JSON object with the "version" that the menu was read with.', Response::HTTP_BAD_REQUEST);
        }

        try {
            if (!$this->access->canManage($this->menus->loadMenu($id))) {
                return $this->forbidden();
            }
            $result = $this->history->restore($id, $revision, $body['version']);
        } catch (MenuNotFound $e) {
            return $this->notFound($e);
        } catch (RevisionNotFound $e) {
            return $this->error('not_found', $e->getMessage(), Response::HTTP_NOT_FOUND);
        } catch (VersionConflict $e) {
            return $this->error('version_conflict', $e->getMessage(), Response::HTTP_CONFLICT);
        } catch (InvalidMenu $e) {
            return $this->invalid('invalid_tree', $e);
        }

        return new JsonResponse($this->treeToArray($result->tree) + ['idMap' => (object) $result->idMap]);
    }

    /**
     * A menu as the page reads it: with what the user may do with it, and the site that a menu of before the scopes would be given.
     *
     * @return array<string, mixed>
     */
    private function menuArray(Menu $menu, ?LocationSummary $root): array
    {
        return $this->mapper->menu($menu, $root) + ['suggestedScope' => $this->suggestedScope($menu), 'canManage' => $this->access->canManage($menu)];
    }

    /** Whether the user may make a menu like this one: for its scope (a menu of before the scopes counts as one for every site). */
    private function mayPlaceMenuFor(MenuDraft $draft): bool
    {
        return $this->access->canCreate($draft->scope);
    }

    private function sameScope(Menu $menu, MenuDraft $draft): bool
    {
        return $draft->scope === $menu->scope && ($draft->scope !== null || $draft->rootLocationId === $menu->rootLocationId);
    }

    private function forbidden(): JsonResponse
    {
        return $this->error('forbidden', 'You may not do this with this menu.', Response::HTTP_FORBIDDEN);
    }

    /**
     * For a menu of before the scopes (a root, no scope): the one site that has this root, which saving the menu would give it.
     */
    private function suggestedScope(Menu $menu): ?string
    {
        if ($menu->scope !== null || $menu->rootLocationId === null) {
            return null;
        }
        $sites = $this->scopes->sitesOfRoot($menu->rootLocationId);

        return \count($sites) === 1 ? $sites[0] : null;
    }

    /** @return array<string, mixed> */
    private function treeToArray(MenuTree $tree): array
    {
        $contents = $this->contents->find(TreeMapper::contentIds($tree->items));

        // The languages of the menu are those of its scope, and the ones in which one of its items already has a text.
        $languages = $this->menuLanguages()->forEditor($tree->menu->scope, $tree->menu->rootLocationId, $tree->items);
        $data = $this->mapper->tree($tree, $languages, $contents, $this->rootOf($tree->menu));
        $data['menu'] = $this->menuArray($tree->menu, $this->rootOf($tree->menu));
        $data['languages'] = $this->languageOptions($languages);

        return $data;
    }

    private function rootOf(Menu $menu): ?LocationSummary
    {
        return $menu->rootLocationId === null ? null : ($this->contents->locations([$menu->rootLocationId])[$menu->rootLocationId] ?? null);
    }

    /** @return list<array{code: string, name: string}> every language that the repository has enabled */
    private function editorLanguages(): array
    {
        return $this->languageOptions($this->languages->codes());
    }

    /**
     * @param list<string> $codes
     *
     * @return list<array{code: string, name: string}>
     */
    private function languageOptions(array $codes): array
    {
        $names = [];
        foreach ($this->languageService->loadLanguages() as $language) {
            $names[$language->languageCode] = $language->name;
        }

        return array_map(static fn (string $code): array => ['code' => $code, 'name' => $names[$code] ?? $code], $codes);
    }

    private function menuLanguages(): MenuLanguages
    {
        return new MenuLanguages($this->languages, $this->scopes);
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
