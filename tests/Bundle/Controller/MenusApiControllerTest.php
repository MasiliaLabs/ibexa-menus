<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Bundle\Controller;

use Ibexa\Contracts\Core\Repository\LanguageService;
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
use Masilia\IbexaMenus\Persistence\DoctrineMenuService;
use Masilia\IbexaMenus\Tests\Support\FakeContentSummaries;
use Masilia\IbexaMenus\Tests\Support\FixedLanguages;
use Masilia\IbexaMenus\Tests\Support\InMemoryMenuRepository;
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

    protected function setUp(): void
    {
        $this->service = new DoctrineMenuService(new InMemoryMenuRepository(), new FixedLanguages(), new RecordingInvalidator(new InMemoryMenuRepository()));
    }

    /** @param list<string> $granted the functions of the module masilia_menu that the user has */
    private function controller(array $granted = ['view', 'manage']): MenusApiController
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
        );

        $authorization = $this->createStub(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')->willReturnCallback(static fn (mixed $attribute): bool => !$attribute instanceof Attribute || ($attribute->module === 'masilia_menu' && \in_array($attribute->function, $granted, true)));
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
}
