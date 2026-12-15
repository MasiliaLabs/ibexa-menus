<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Bundle\Controller;

use Ibexa\Contracts\Core\Repository\LanguageService;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\Repository\Values\Content\Language;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Masilia\Bundle\IbexaMenus\Controller\MenusApiController;
use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\Contracts\IbexaMenus\Value\MenuDraft;
use Masilia\IbexaMenus\Api\ContentSummary;
use Masilia\IbexaMenus\Api\LocationSummary;
use Masilia\IbexaMenus\Api\TreeMapper;
use Masilia\IbexaMenus\Exchange\MenuExporter;
use Masilia\IbexaMenus\History\MenuHistory;
use Masilia\IbexaMenus\History\RepositoryRevisionRecorder;
use Masilia\IbexaMenus\Persistence\DoctrineMenuService;
use Masilia\IbexaMenus\Tests\Support\FakeContentSummaries;
use Masilia\IbexaMenus\Tests\Support\FixedContentReferences;
use Masilia\IbexaMenus\Tests\Support\FixedHistorySettings;
use Masilia\IbexaMenus\Tests\Support\FixedLanguages;
use Masilia\IbexaMenus\Tests\Support\FixedRevisionAuthors;
use Masilia\IbexaMenus\Tests\Support\InMemoryMenuRepository;
use Masilia\IbexaMenus\Tests\Support\Installation;
use Masilia\IbexaMenus\Tests\Support\Permissions;
use Masilia\IbexaMenus\Tests\Support\RecordingInvalidator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

final class MenusApiControllerTest extends TestCase
{
    private MenuService $service;
    private MenuHistory $history;

    protected function setUp(): void
    {
        $repository = new InMemoryMenuRepository();
        $authors = new FixedRevisionAuthors(14);
        $this->service = new DoctrineMenuService($repository, new FixedLanguages(), new RecordingInvalidator($repository), Installation::scopes(), new RepositoryRevisionRecorder($repository, new FixedHistorySettings(20), $authors));
        $this->history = new MenuHistory($this->service, $repository, $authors);
    }

    /**
     * @param list<string>                $granted the functions of the module masilia_menu that the user has, without limitation
     * @param array<string, list<string>> $limited the functions that the user has for some siteaccesses only (limitation SiteAccess)
     */
    private function controller(array $granted = ['view', 'manage'], array $limited = []): MenusApiController
    {
        $languages = $this->createStub(LanguageService::class);
        $languages->method('loadLanguages')->willReturn([
            new Language(['languageCode' => 'eng-GB', 'name' => 'English (United Kingdom)', 'enabled' => true]),
            new Language(['languageCode' => 'fre-FR', 'name' => 'French', 'enabled' => true]),
            new Language(['languageCode' => 'ger-DE', 'name' => 'German', 'enabled' => true]),
        ]);
        $config = $this->createStub(ConfigResolverInterface::class);
        $config->method('getParameter')->willReturn(['main' => 'menu.type.main', 'menu_footer' => 'menu.type.footer']);
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => strtoupper($id));

        $controller = new MenusApiController(
            $this->service,
            new TreeMapper(),
            new FakeContentSummaries([12 => new ContentSummary(12, 'About', 184, true, false)], [62 => new LocationSummary(62, 'Home', ['Sites', 'IMAL'])]),
            new FixedLanguages(),
            $languages,
            $config,
            $translator,
            Installation::scopes(),
            Permissions::access($this->createStub(PermissionResolver::class), array_fill_keys($granted, true) + $limited),
            $this->history,
            new MenuExporter($this->service, new FixedLanguages(), new FixedContentReferences()),
        );

        $authorization = $this->createStub(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')->willReturnCallback(static fn (mixed $attribute): bool => !$attribute instanceof Attribute || ($attribute->module === 'masilia_menu' && (\in_array($attribute->function, $granted, true) || isset($limited[$attribute->function]))));
        $container = new Container();
        $container->set('security.authorization_checker', $authorization);
        $controller->setContainer($container);

        return $controller;
    }

    /** @param array<mixed>|string|null $body null for no body */
    private function request(string $method, array|string|null $body): Request
    {
        $content = $body === null ? '' : (\is_string($body) ? $body : json_encode($body, \JSON_THROW_ON_ERROR));

        return Request::create('/x', $method, [], [], [], ['CONTENT_TYPE' => 'application/json'], $content);
    }

    /** @return array<string, mixed> */
    private function json(Response $response): array
    {
        self::assertInstanceOf(JsonResponse::class, $response);

        return json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
    }

    /** @return int the id of a menu "Main" (type main, root 62) with a group that holds a content item */
    private function seed(): int
    {
        $menu = $this->service->createMenu(new MenuDraft('Main', 'main', 62));
        $this->service->saveTree($menu->id, [
            new ItemDraft(ItemKind::Container, LocalizedText::of(['eng-GB' => 'Group']), LocalizedText::empty(), children: [
                new ItemDraft(ItemKind::Content, LocalizedText::empty(), LocalizedText::empty(), contentId: 12),
            ]),
        ], $this->service->loadTree($menu->id)->version);

        return $menu->id;
    }

    public function testTheListGivesTheMenusTheTypesTheLanguagesAndWhatTheUserMayDo(): void
    {
        $this->seed();
        $this->service->createMenu(new MenuDraft('Odd', 'special', 1));

        $data = $this->json($this->controller()->list());

        self::assertSame(['Main', 'Odd'], array_column($data['menus'], 'name'));
        self::assertSame([['id' => 'main', 'label' => 'MENU.TYPE.MAIN'], ['id' => 'menu_footer', 'label' => 'MENU.TYPE.FOOTER'], ['id' => 'special', 'label' => 'SPECIAL']], $data['types'], 'A type found in the data is listed too.');
        self::assertSame([['code' => 'eng-GB', 'name' => 'English (United Kingdom)'], ['code' => 'fre-FR', 'name' => 'French']], $data['languages'], 'Only the languages the editor works in.');
        self::assertSame('Home', $data['menus'][0]['root']['name']);
        self::assertNull($data['menus'][1]['root'], 'A root that cannot be read is no name.');
        self::assertTrue($data['canManage']);
        self::assertFalse($this->json($this->controller(['view'])->list())['canManage']);
    }

    public function testTheListOffersTheScopesAndSuggestsTheSiteOfAMenuOfBeforeTheScopes(): void
    {
        $this->seed();
        $this->service->createMenu(new MenuDraft('Arabic', 'main', null, null, 'site_ar'));
        $this->service->createMenu(new MenuDraft('Unknown root', 'special', 999));

        $data = $this->json($this->controller()->list());
        $menus = array_column($data['menus'], null, 'name');

        self::assertSame('site_group', $menus['Main']['suggestedScope'], 'root 62 is the root of one site: saving the menu with it gives the menu that site');
        self::assertNull($menus['Main']['scope']);
        self::assertSame('site_ar', $menus['Arabic']['scope']);
        self::assertNull($menus['Arabic']['suggestedScope'], 'a menu that has a scope has nothing to suggest');
        self::assertNull($menus['Unknown root']['suggestedScope'], 'no site has this root');
        self::assertContains(['id' => null, 'canCreate' => true, 'kind' => 'all', 'site' => null, 'siteaccesses' => ['africa_integrates', 'mattcch', 'site', 'site_ar', 'site_fr'], 'languages' => [['code' => 'eng-GB', 'name' => 'English (United Kingdom)'], ['code' => 'fre-FR', 'name' => 'French']], 'root' => null], $data['scopes']);
        $site = array_values(array_filter($data['scopes'], static fn (array $scope): bool => $scope['id'] === 'site_group'))[0];
        self::assertSame(['site', ['site', 'site_ar', 'site_fr'], ['id' => 62, 'name' => 'Home']], [$site['kind'], $site['siteaccesses'], $site['root']]);
    }

    public function testEachScopeOfTheListAndEachMenuLoadedHasTheLanguagesOfItsSiteaccesses(): void
    {
        $french = $this->service->createMenu(new MenuDraft('French', 'main', null, null, 'site_fr'));
        $this->service->saveTree($french->id, [
            new ItemDraft(ItemKind::Link, LocalizedText::of(['eng-GB' => 'Home', 'fre-FR' => 'Accueil']), LocalizedText::of(['eng-GB' => '/', 'fre-FR' => '/'])),
        ], $this->service->loadTree($french->id)->version);
        $plain = $this->service->createMenu(new MenuDraft('Plain', 'menu_footer', null, null, 'mattcch_group'));

        $scopes = array_column($this->json($this->controller()->list())['scopes'], 'languages', 'id');
        $code = static fn (array $languages): array => array_column($languages, 'code');

        self::assertSame(['fre-FR'], $code($scopes['site_fr']), 'the French siteaccess is written in French');
        self::assertSame(['eng-GB'], $code($scopes['site_ar']), 'Arabic is not enabled in the repository: only its fallback');
        self::assertSame(['eng-GB', 'fre-FR'], $code($scopes['site_group']));
        self::assertSame(['fre-FR', 'eng-GB'], $code($this->json($this->controller()->load($french->id))['languages']), 'the scope first, then the language in which an item already has a text: nothing is hidden');
        self::assertSame(['eng-GB'], $code($this->json($this->controller()->load($plain->id))['languages']));
    }

    public function testAMenuForASiteaccessIsCreatedAndTheSameScopeTwiceIs409(): void
    {
        $created = $this->json($this->controller()->create($this->request('POST', ['name' => 'Arabic', 'type' => 'main', 'scope' => 'site_ar'])));

        self::assertSame('site_ar', $created['menu']['scope']);
        self::assertSame(62, $created['menu']['rootLocationId'], 'the root follows from the scope');
        $again = $this->controller()->create($this->request('POST', ['name' => 'Again', 'type' => 'main', 'scope' => 'site_ar']));
        self::assertSame(409, $again->getStatusCode());
        self::assertSame(201, $this->controller()->create($this->request('POST', ['name' => 'Its site', 'type' => 'main', 'scope' => 'site_group']))->getStatusCode(), 'a site and one of its siteaccesses may both have a menu of a type');
        self::assertSame(422, $this->controller()->create($this->request('POST', ['name' => 'Nowhere', 'type' => 'main', 'scope' => 'nowhere']))->getStatusCode());
    }

    public function testSavingTheHeaderWithAScopeMovesTheMenuToIt(): void
    {
        $id = $this->seed();
        $version = $this->json($this->controller()->load($id))['version'];

        $saved = $this->json($this->controller()->save($this->request('PUT', ['version' => $version, 'items' => $this->json($this->controller()->load($id))['items'], 'menu' => ['name' => 'Main', 'type' => 'main', 'scope' => 'site_group']]), $id));

        self::assertSame(['site_group', 62], [$saved['menu']['scope'], $saved['menu']['rootLocationId']], 'a menu of before the scopes is given its site');
    }

    public function testALimitedUserSeesAndChangesTheMenusOfTheirSiteaccessesOnly(): void
    {
        $arabic = $this->service->createMenu(new MenuDraft('Arabic', 'main', null, null, 'site_ar'));
        $mattcch = $this->service->createMenu(new MenuDraft('Mattcch', 'main', null, null, 'mattcch_group'));
        $every = $this->service->createMenu(new MenuDraft('Every site', 'footer'));
        $user = $this->controller([], ['view' => ['site_ar'], 'manage' => ['site_ar']]);

        $list = $this->json($user->list());
        $menus = array_column($list['menus'], null, 'name');

        self::assertSame(['Arabic'], array_keys($menus), 'a menu of another site, or for every site, is not even listed');
        self::assertTrue($menus['Arabic']['canManage']);
        self::assertTrue($list['canManage'], 'the user may change some menus');
        $scopes = array_column($list['scopes'], 'canCreate', 'id');
        self::assertSame([true, true, false, false], [$scopes['site_ar'], $scopes['site_group'], $scopes['mattcch_group'], $scopes[null]], 'a site needs one of its siteaccesses, every site needs all of them');
    }

    public function testEachRouteRefusesAMenuTheUserMayNotReachWith403(): void
    {
        $mattcch = $this->service->createMenu(new MenuDraft('Mattcch', 'main', null, null, 'mattcch_group'));
        $version = $this->service->loadTree($mattcch->id)->version;
        $user = $this->controller([], ['view' => ['site_ar'], 'manage' => ['site_ar']]);

        self::assertSame(403, $user->load($mattcch->id)->getStatusCode());
        self::assertSame(403, $user->save($this->request('PUT', ['version' => $version, 'items' => []]), $mattcch->id)->getStatusCode());
        self::assertSame(403, $user->delete($mattcch->id)->getStatusCode());
        self::assertSame(403, $user->create($this->request('POST', ['name' => 'New', 'type' => 'footer', 'scope' => 'mattcch_group']))->getStatusCode());
        self::assertSame(403, $user->create($this->request('POST', ['name' => 'New', 'type' => 'footer', 'scope' => null]))->getStatusCode(), 'every site needs every siteaccess');
        self::assertSame(201, $user->create($this->request('POST', ['name' => 'New', 'type' => 'footer', 'scope' => 'site_ar']))->getStatusCode());
        self::assertSame($mattcch->name, $this->service->loadMenu($mattcch->id)->name, 'nothing was changed');
    }

    public function testAUserWhoMayOnlyViewReadsButDoesNotChange(): void
    {
        $arabic = $this->service->createMenu(new MenuDraft('Arabic', 'main', null, null, 'site_ar'));
        $viewer = $this->controller([], ['view' => ['site_ar'], 'manage' => ['mattcch']]);

        self::assertSame(200, $viewer->load($arabic->id)->getStatusCode());
        self::assertFalse($this->json($viewer->load($arabic->id))['menu']['canManage']);
        self::assertSame(403, $viewer->delete($arabic->id)->getStatusCode());
    }

    public function testMovingAMenuToAnotherScopeNeedsTheRightThereToo(): void
    {
        $arabic = $this->service->createMenu(new MenuDraft('Arabic', 'main', null, null, 'site_ar'));
        $tree = $this->service->loadTree($arabic->id);
        $user = $this->controller([], ['view' => ['site_ar', 'mattcch'], 'manage' => ['site_ar']]);
        $header = static fn (string $scope): array => ['version' => $tree->version, 'items' => [], 'menu' => ['name' => 'Arabic', 'type' => 'main', 'scope' => $scope]];

        self::assertSame(403, $user->save($this->request('PUT', $header('mattcch_group')), $arabic->id)->getStatusCode());
        self::assertSame('site_ar', $this->service->loadMenu($arabic->id)->scope);
        self::assertSame(200, $user->save($this->request('PUT', $header('site_ar')), $arabic->id)->getStatusCode());
    }

    public function testAMenuIsLoadedWithItsTreeAndTheStateOfTheContent(): void
    {
        $id = $this->seed();

        $data = $this->json($this->controller()->load($id));

        self::assertSame($id, $data['menu']['id']);
        self::assertSame(['id' => 62, 'name' => 'Home', 'path' => ['Sites', 'IMAL']], $data['menu']['root'], 'The root is told by name for the picker.');
        self::assertNotSame('', $data['version']);
        self::assertSame('container', $data['items'][0]['kind']);
        self::assertSame(['id' => 12, 'name' => 'About', 'locationId' => 184, 'available' => true, 'hidden' => false], $data['items'][0]['children'][0]['content']);
    }

    public function testAMenuThatDoesNotExistIs404(): void
    {
        $response = $this->controller()->load(404);

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('not_found', $this->json($response)['error']['code']);
        self::assertSame(404, $this->controller()->delete(404)->getStatusCode());
        self::assertSame(404, $this->controller()->save($this->request('PUT', ['version' => 'v', 'items' => []]), 404)->getStatusCode());
    }

    public function testAMenuIsCreatedAndATypeAndRootTakenTwiceIs409(): void
    {
        $created = $this->controller()->create($this->request('POST', ['name' => ' Footer ', 'type' => 'menu_footer', 'rootLocationId' => 62]));

        self::assertSame(201, $created->getStatusCode());
        self::assertSame('Footer', $this->json($created)['menu']['name']);

        $again = $this->controller()->create($this->request('POST', ['name' => 'Other', 'type' => 'menu_footer', 'rootLocationId' => 62]));
        self::assertSame(409, $again->getStatusCode());
        self::assertSame('duplicate_menu', $this->json($again)['error']['code']);
        self::assertSame('menu.type', $this->json($again)['problems'][0]['path'], 'The field at fault: a 409 with no problem is a version conflict.');
    }

    public function testACreateThatIsNoMenuIsRefused(): void
    {
        self::assertSame(400, $this->controller()->create($this->request('POST', 'not json'))->getStatusCode());
        self::assertSame(400, $this->controller()->create($this->request('POST', '[1'))->getStatusCode());

        $response = $this->controller()->create($this->request('POST', ['name' => 5]));
        self::assertSame(422, $response->getStatusCode());
        self::assertSame('menu.name', $this->json($response)['problems'][0]['path']);

        $blank = $this->controller()->create($this->request('POST', ['name' => '  ']));
        self::assertSame(422, $blank->getStatusCode(), 'The planner of the service refuses a menu without a name.');
    }

    public function testTheTreeIsSavedAndTheNewItemsAreMappedToTheirIds(): void
    {
        $id = $this->seed();
        $tree = $this->json($this->controller()->load($id));

        $response = $this->controller()->save($this->request('PUT', [
            'version' => $tree['version'],
            'menu' => ['name' => 'Main menu', 'type' => 'main', 'rootLocationId' => 62],
            'items' => [
                ['kind' => 'link', 'key' => 'k1', 'name' => ['eng-GB' => 'Home'], 'url' => ['eng-GB' => '/']],
                ['kind' => 'container', 'id' => $tree['items'][0]['id'], 'name' => ['eng-GB' => 'Group', 'fre-FR' => 'Groupe'], 'children' => [
                    ['kind' => 'content', 'id' => $tree['items'][0]['children'][0]['id'], 'contentId' => 12],
                ]],
            ],
        ]), $id);

        self::assertSame(200, $response->getStatusCode());
        $saved = $this->json($response);
        self::assertSame('Main menu', $saved['menu']['name']);
        self::assertSame(['Home', 'Group'], array_column(array_column($saved['items'], 'name'), 'eng-GB'));
        self::assertSame('Groupe', $saved['items'][1]['name']['fre-FR']);
        self::assertSame(['k1'], array_keys($saved['idMap']));
        self::assertSame($saved['items'][0]['id'], $saved['idMap']['k1']);
        self::assertNotSame($tree['version'], $saved['version']);
    }

    public function testASaveOfAnOldVersionIs409AndChangesNothing(): void
    {
        $id = $this->seed();
        $old = $this->json($this->controller()->load($id))['version'];
        $this->controller()->save($this->request('PUT', ['version' => $old, 'items' => [['kind' => 'link', 'name' => ['eng-GB' => 'A'], 'url' => ['eng-GB' => '/a']]]]), $id);

        $stale = $this->controller()->save($this->request('PUT', ['version' => $old, 'items' => []]), $id);

        self::assertSame(409, $stale->getStatusCode());
        self::assertSame('version_conflict', $this->json($stale)['error']['code']);
        self::assertSame([], $this->json($stale)['problems']);
        self::assertCount(1, $this->json($this->controller()->load($id))['items']);
    }

    public function testASaveThatBreaksTheRulesIs422WithThePathsOfTheProblems(): void
    {
        $id = $this->seed();
        $version = $this->json($this->controller()->load($id))['version'];

        $unknown = $this->controller()->save($this->request('PUT', ['version' => $version, 'items' => [['kind' => 'menu']]]), $id);
        self::assertSame(422, $unknown->getStatusCode());
        self::assertSame('invalid_tree', $this->json($unknown)['error']['code']);
        self::assertSame('items.0.kind', $this->json($unknown)['problems'][0]['path']);

        $unsafe = $this->controller()->save($this->request('PUT', ['version' => $version, 'items' => [['kind' => 'link', 'name' => ['eng-GB' => 'X'], 'url' => ['eng-GB' => 'javascript:alert(1)']]]]), $id);
        self::assertSame(422, $unsafe->getStatusCode());
        self::assertNotSame([], $this->json($unsafe)['problems']);
        self::assertCount(1, $this->json($this->controller()->load($id))['items'], 'Nothing was saved.');
    }

    public function testASaveNeedsTheVersionItWasReadWith(): void
    {
        $id = $this->seed();

        self::assertSame(400, $this->controller()->save($this->request('PUT', ['items' => []]), $id)->getStatusCode());
        self::assertSame(400, $this->controller()->save($this->request('PUT', ['version' => '', 'items' => []]), $id)->getStatusCode());
        self::assertSame(400, $this->controller()->save($this->request('PUT', 'nope'), $id)->getStatusCode());
        self::assertSame(422, $this->controller()->save($this->request('PUT', ['version' => 'v']), $id)->getStatusCode(), 'No list of items at all is not an empty menu.');
    }

    public function testAMenuIsDeleted(): void
    {
        $id = $this->seed();

        self::assertSame(204, $this->controller()->delete($id)->getStatusCode());
        self::assertSame(404, $this->controller()->load($id)->getStatusCode());
    }

    public function testTheWritesNeedManageAndTheReadsNeedView(): void
    {
        $id = $this->seed();
        $reader = $this->controller(['view']);
        $writes = [
            'create' => static fn () => $reader->create(Request::create('/x', 'POST', content: '{"name":"A"}')),
            'save' => static fn () => $reader->save(Request::create('/x', 'PUT', content: '{"version":"v","items":[]}'), $id),
            'delete' => static fn () => $reader->delete($id),
        ];

        foreach ($writes as $name => $write) {
            try {
                $write();
                self::fail($name.' must be refused without masilia_menu/manage.');
            } catch (AccessDeniedException) {
                self::addToAssertionCount(1);
            }
        }
        self::assertSame(200, $reader->load($id)->getStatusCode());
        self::assertSame(200, $reader->list()->getStatusCode());
        self::assertSame(1, \count($this->service->listMenus()), 'Nothing was written.');
    }

    public function testNoAccessToTheMenusIsRefusedForTheReads(): void
    {
        $this->expectException(AccessDeniedException::class);

        $this->controller([])->performAccessCheck();
    }

    /** @return array{0: int, 1: string} the id of a menu with two saves in its history and the version it is in */
    private function seedWithHistory(): array
    {
        $id = $this->seed();
        $tree = $this->service->loadTree($id);
        $this->service->saveTree($id, [new ItemDraft(ItemKind::Link, LocalizedText::of(['eng-GB' => 'Docs']), LocalizedText::of(['eng-GB' => '/docs']), key: 'docs')], $tree->version);

        return [$id, $this->service->loadTree($id)->version];
    }

    public function testTheHistoryOfAMenuIsListedNewestFirstWithWhoAndWhat(): void
    {
        [$id] = $this->seedWithHistory();

        $data = $this->json($this->controller(['view'])->revisions($id));

        $revisions = $data['revisions'];
        self::assertCount(3, $revisions, 'the baseline, then the two saves');
        self::assertTrue($revisions[0]['current']);
        self::assertSame([14, 14, null], array_column($revisions, 'userId'));
        self::assertSame('Editor Edith', $revisions[0]['userName']);
        self::assertTrue($revisions[2]['baseline']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T/', $revisions[0]['createdAt']);
        self::assertSame(1, $revisions[0]['summary']['added']);
    }

    public function testTheHistoryNeedsTheRightToSeeTheMenu(): void
    {
        [$id] = $this->seedWithHistory();

        self::assertSame(403, $this->controller([], ['view' => ['mattcch']])->revisions($id)->getStatusCode(), 'a menu of another site');
        self::assertSame(404, $this->controller()->revisions(9999)->getStatusCode());
    }

    public function testARevisionIsRestoredAsASaveOverTheVersionTheEditorRead(): void
    {
        [$id, $version] = $this->seedWithHistory();
        $revisions = $this->json($this->controller()->revisions($id))['revisions'];

        $response = $this->controller()->restore($this->request('POST', ['version' => $version]), $id, $revisions[1]['id']);

        self::assertSame(200, $response->getStatusCode());
        $data = $this->json($response);
        self::assertSame(['Group'], array_map(static fn (array $item): string => $item['name']['eng-GB'], $data['items']), 'the menu is as the first save left it');
        self::assertNotSame($version, $data['version']);
    }

    public function testARestoreNeedsManageAndAVersionAndAKnownRevision(): void
    {
        [$id, $version] = $this->seedWithHistory();
        $revision = $this->json($this->controller()->revisions($id))['revisions'][1]['id'];

        try {
            $this->controller(['view'])->restore($this->request('POST', ['version' => $version]), $id, $revision);
            self::fail('A user who may only view restored a revision.');
        } catch (AccessDeniedException) {
        }
        self::assertSame(403, $this->controller([], ['view' => ['site'], 'manage' => ['mattcch']])->restore($this->request('POST', ['version' => $version]), $id, $revision)->getStatusCode(), 'manage of another site');
        self::assertSame(400, $this->controller()->restore($this->request('POST', []), $id, $revision)->getStatusCode());
        self::assertSame(404, $this->controller()->restore($this->request('POST', ['version' => $version]), $id, 9999)->getStatusCode());
        self::assertSame(404, $this->controller()->restore($this->request('POST', ['version' => $version]), 9999, $revision)->getStatusCode());
        self::assertSame($version, $this->service->loadTree($id)->version, 'nothing was changed');
    }

    public function testARestoreOverAMenuThatChangedSinceIsAConflict(): void
    {
        [$id, $version] = $this->seedWithHistory();
        $revision = $this->json($this->controller()->revisions($id))['revisions'][1]['id'];

        $response = $this->controller()->restore($this->request('POST', ['version' => 'a-stale-version']), $id, $revision);

        self::assertSame(409, $response->getStatusCode());
        self::assertSame('version_conflict', $this->json($response)['error']['code']);
        self::assertSame($version, $this->service->loadTree($id)->version);
    }

    public function testAMenuIsExportedAsTheFileOfTheConsoleWithAFileName(): void
    {
        $id = $this->seed();

        $response = $this->controller(['view'])->export($id);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('attachment; filename="menu-main-'.$id.'.json"', $response->headers->get('Content-Disposition'));
        $document = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('masilia-menus/1', $document['format']);
        self::assertSame(['Main'], array_column($document['menus'], 'name'), 'only this menu');
        self::assertSame('Group', $document['menus'][0]['items'][0]['name']['eng-GB'] ?? $document['menus'][0]['items'][0]['name']);
    }

    public function testAMenuOfAnotherSiteIsNotExportedAndOneThatDoesNotExistIsNotFound(): void
    {
        $id = $this->seed();

        self::assertSame(403, $this->controller([], ['view' => ['mattcch']])->export($id)->getStatusCode());
        self::assertSame(404, $this->controller()->export(9999)->getStatusCode());
    }
}
