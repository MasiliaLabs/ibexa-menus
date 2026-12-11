<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Support;

use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\Contracts\IbexaMenus\Value\MenuDraft;
use Masilia\IbexaMenus\Persistence\DoctrineMenuService;

/** Menus in the in-memory repository, for the tests of what reads them. */
final class MenusFixture
{
    public DoctrineMenuService $service;

    public function __construct()
    {
        $repository = new InMemoryMenuRepository();
        $this->service = new DoctrineMenuService($repository, new FixedLanguages(), new RecordingInvalidator($repository), Installation::scopes());
    }

    /**
     * A menu: Home (a link), About (the page of the content `$aboutContent`) with the page `$pageContent` under it, then a group Tools
     * with a link under it.
     *
     * @return array{menu: int, about: int, page: int, group: int, tool: int}
     */
    public function menu(string $name, ?string $type, ?int $root, int $aboutContent = 184, int $pageContent = 12, ?string $scope = null): array
    {
        $menu = $this->service->createMenu(new MenuDraft($name, $type, $root, null, $scope));
        $result = $this->service->saveTree($menu->id, [
            new ItemDraft(ItemKind::Link, LocalizedText::of(['eng-GB' => 'Home', 'fre-FR' => 'Accueil']), LocalizedText::of(['eng-GB' => '/']), null, true, null, null, 'home'),
            new ItemDraft(ItemKind::Content, LocalizedText::empty(), LocalizedText::empty(), null, true, $aboutContent, null, 'about', null, [
                new ItemDraft(ItemKind::Content, LocalizedText::empty(), LocalizedText::empty(), null, true, $pageContent, null, 'page'),
            ]),
            new ItemDraft(ItemKind::Container, LocalizedText::of(['eng-GB' => 'Tools']), LocalizedText::empty(), null, true, null, null, 'group', null, [
                new ItemDraft(ItemKind::Link, LocalizedText::of(['eng-GB' => 'Docs']), LocalizedText::of(['eng-GB' => '/docs']), null, true, null, null, 'tool'),
            ]),
        ], $this->service->loadTree($menu->id)->version);

        return ['menu' => $menu->id, 'about' => $result->idMap['about'], 'page' => $result->idMap['page'], 'group' => $result->idMap['group'], 'tool' => $result->idMap['tool']];
    }
}
