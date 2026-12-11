<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Exchange;

use Masilia\Contracts\IbexaMenus\Exception\InvalidMenu;
use Masilia\IbexaMenus\Api\TreeMapper;
use Masilia\IbexaMenus\Exchange\DocumentMapper;
use Masilia\IbexaMenus\Exchange\ImportAction;
use Masilia\IbexaMenus\Exchange\MenuExporter;
use Masilia\IbexaMenus\Exchange\MenuImporter;
use Masilia\IbexaMenus\Tests\Support\FixedContentReferences;
use Masilia\IbexaMenus\Tests\Support\FixedLanguages;
use Masilia\IbexaMenus\Tests\Support\Installation;
use Masilia\IbexaMenus\Tests\Support\MenusFixture;
use PHPUnit\Framework\TestCase;

final class MenusExchangeTest extends TestCase
{
    /** @return array{MenusFixture, MenuExporter, MenuImporter} */
    private function environment(?FixedContentReferences $references = null): array
    {
        $fixture = new MenusFixture();
        $references ??= new FixedContentReferences();
        $languages = new FixedLanguages();
        $exporter = new MenuExporter($fixture->service, $languages, $references);

        return [$fixture, $exporter, new MenuImporter($fixture->service, new DocumentMapper($references, new TreeMapper()), $exporter, $languages, Installation::scopes())];
    }

    /** What a file looks like once it has been written and read back. */
    private function viaJson(mixed $document): array
    {
        return json_decode(json_encode($document, \JSON_THROW_ON_ERROR), true, 512, \JSON_THROW_ON_ERROR);
    }

    public function testExportImportRoundTripIsIdentical(): void
    {
        [$source, $exporter] = $this->environment();
        $source->menu('Main', 'main', null, 184, 12, 'site_group');
        $source->menu('Footer', 'footer', null, 184, 12, 'africa_group');
        $source->menu('Every site', null, null);
        $source->menu('Arabic', 'main', null, 184, 12, 'site_ar');
        $source->menu('Site', 'main', null, 184, 12, 'mattcch_group');
        $file = $this->viaJson($exporter->export()->document);

        [$target, $targetExporter, $importer] = $this->environment();
        $report = $importer->import($file);

        self::assertSame(array_fill(0, 5, ImportAction::Created), array_map(static fn ($o) => $o->action, $report->outcomes));
        self::assertSame($file, $this->viaJson($targetExporter->export()->document), 'the menus that come out are the menus that went in');
        self::assertCount(5, $target->service->listMenus());
    }

    public function testTheFileNamesSitesAndContentsByRemoteIdAndLeavesOutDefaults(): void
    {
        [$fixture, $exporter] = $this->environment();
        $fixture->menu('Main', 'main', 62);

        $document = $exporter->export()->document;
        $menu = $document['menus'][0];

        self::assertSame('masilia-menus/1', $document['format']);
        self::assertSame(['name', 'type', 'remote_id', 'root_location_remote_id', 'items'], array_keys($menu));
        self::assertSame('home', $menu['root_location_remote_id']);
        self::assertSame(['remote_id', 'kind', 'content', 'children'], array_keys($menu['items'][1]), 'a content item has no name, address, target or active');
        self::assertSame(['remote_id' => 'about'], $menu['items'][1]['content']);
        self::assertSame(['remote_id', 'kind', 'name', 'children'], array_keys($menu['items'][2]), 'a group has no address');
        self::assertSame(['eng-GB' => 'Home', 'fre-FR' => 'Accueil'], $menu['items'][0]['name']);
    }

    public function testAMenuForEverySiteIsExportedWithANullScope(): void
    {
        [$fixture, $exporter] = $this->environment();
        $fixture->menu('Every site', 'main', null);

        $menu = $exporter->export()->document['menus'][0];

        self::assertArrayHasKey('scope', $menu);
        self::assertNull($menu['scope']);
        self::assertArrayNotHasKey('root_location_id', $menu);
    }

    public function testAMenuWithAScopeIsExportedByScopeAndNotByRoot(): void
    {
        [$fixture, $exporter] = $this->environment();
        $fixture->menu('Arabic', 'main', null, 184, 12, 'site_ar');

        $menu = $exporter->export()->document['menus'][0];

        self::assertSame(['name', 'type', 'remote_id', 'scope', 'items'], array_keys($menu));
        self::assertSame('site_ar', $menu['scope']);
    }

    public function testAMenuOfASiteaccessIsFoundByTypeAndScopeWhenTheRemoteIdIsNewAndImportingItAgainChangesNothing(): void
    {
        [$fixture, , $importer] = $this->environment();
        $ids = $fixture->menu('Main', 'main', null, 184, 12, 'site_group');
        $fixture->menu('Arabic', 'main', null, 184, 12, 'site_ar');
        $document = ['name' => 'Main', 'type' => 'main', 'remote_id' => 'from-elsewhere', 'scope' => 'site_group'];

        $report = $importer->import(['format' => 'masilia-menus/1', 'menus' => [$document + ['items' => []]]]);

        self::assertSame(ImportAction::Updated, $report->outcomes[0]->action);
        self::assertSame($ids['menu'], $report->outcomes[0]->menuId);
        self::assertCount(2, $fixture->service->listMenus(), 'the menu of the site and the one of its siteaccess are two menus');
        self::assertSame(ImportAction::Unchanged, $importer->import(['format' => 'masilia-menus/1', 'menus' => [$document]])->outcomes[0]->action, 'a scope is a header: its root follows from it and is not compared');
    }

    public function testAFileOfBeforeTheScopesGivesItsMenusTheSiteThatHasTheirRootOnce(): void
    {
        [$fixture, , $importer] = $this->environment();
        $old = ['format' => 'masilia-menus/1', 'menus' => [
            ['name' => 'Main', 'type' => 'main', 'remote_id' => 'm1', 'root_location_remote_id' => 'home', 'items' => []],
            ['name' => 'Lost', 'type' => 'main', 'remote_id' => 'm2', 'root_location_id' => 999, 'items' => []],
        ]];

        $importer->import($old);

        $menus = array_column(array_map(static fn ($menu): array => [$menu->name, [$menu->scope, $menu->rootLocationId]], $fixture->service->listMenus()), 1, 0);
        self::assertSame(['site_group', 62], $menus['Main'], 'the one site that has the location of the file');
        self::assertSame([null, 999], $menus['Lost'], 'no site has it: it stays a menu of its location');
        self::assertSame(0, $importer->import($old)->changes(), 'the second time nothing changes');
    }

    public function testAScopeThatDoesNotExistIsRefusedAtImport(): void
    {
        [, , $importer] = $this->environment();

        $report = $importer->import(['format' => 'masilia-menus/1', 'menus' => [['name' => 'Lost', 'type' => 'main', 'scope' => 'nowhere', 'items' => []]]]);

        self::assertSame(ImportAction::Failed, $report->outcomes[0]->action);
    }

    public function testWhatHasNoRemoteIdIsExportedByIdWithAWarning(): void
    {
        [$fixture, $exporter] = $this->environment(new FixedContentReferences(['about' => 184], ['other-site' => 313]));
        $fixture->menu('Main', 'main', 62);

        $result = $exporter->export();

        self::assertSame(62, $result->document['menus'][0]['root_location_id']);
        self::assertSame(['id' => 12], $result->document['menus'][0]['items'][1]['children'][0]['content']);
        self::assertCount(2, $result->warnings);
        self::assertStringContainsString('root location 62', $result->warnings[0]);
        self::assertStringContainsString('content 12', $result->warnings[1]);
    }

    public function testOnlyTheMenusAskedForAreExported(): void
    {
        [$fixture, $exporter] = $this->environment();
        $fixture->menu('One', 'one', 62);
        $two = $fixture->menu('Two', 'two', 62);

        $document = $exporter->export([$two['menu']])->document;

        self::assertCount(1, $document['menus']);
        self::assertSame('Two', $document['menus'][0]['name']);
    }

    public function testImportingTheFileAgainChangesNothing(): void
    {
        [$fixture, $exporter, $importer] = $this->environment();
        $fixture->menu('Main', 'main', null, 184, 12, 'site_group');
        $fixture->menu('Footer', 'footer', null, 184, 12, 'site_group');
        $file = $this->viaJson($exporter->export()->document);
        $before = $fixture->service->loadTree($fixture->service->findMenuForScope('main', 'site_group')?->id ?? 0);

        foreach ([true, false] as $dryRun) {
            $report = $importer->import($file, $dryRun);
            self::assertSame(0, $report->changes());
            self::assertSame(2, $report->count(ImportAction::Unchanged));
        }
        self::assertSame($before->version, $fixture->service->loadTree($before->menu->id)->version);
    }

    public function testADryRunSaysWhatWouldChangeAndWritesNothing(): void
    {
        [$fixture, $exporter, $importer] = $this->environment();
        $ids = $fixture->menu('Main', 'main', 62);
        $file = $this->viaJson($exporter->export()->document);
        $file['menus'][0]['name'] = 'Renamed';
        $file['menus'][0]['items'][0]['name']['eng-GB'] = 'Start';
        $file['menus'][] = ['name' => 'New', 'type' => 'new', 'root_location_remote_id' => 'home', 'items' => []];
        $version = $fixture->service->loadTree($ids['menu'])->version;

        $report = $importer->import($file, true);

        self::assertSame([ImportAction::Updated, ImportAction::Created], array_map(static fn ($o) => $o->action, $report->outcomes));
        self::assertSame(2, $report->changes());
        self::assertSame($version, $fixture->service->loadTree($ids['menu'])->version);
        self::assertSame('Main', $fixture->service->loadMenu($ids['menu'])->name);
        self::assertCount(1, $fixture->service->listMenus());
    }

    public function testAnImportUpdatesTheMenuAndKeepsTheIdsOfItsItems(): void
    {
        [$fixture, $exporter, $importer] = $this->environment();
        $ids = $fixture->menu('Main', 'main', 62);
        $file = $this->viaJson($exporter->export()->document);
        $file['menus'][0]['name'] = 'Renamed';
        $file['menus'][0]['items'][0]['name']['eng-GB'] = 'Start';
        array_pop($file['menus'][0]['items']);

        $report = $importer->import($file);

        self::assertSame([ImportAction::Updated], array_map(static fn ($o) => $o->action, $report->outcomes));
        $tree = $fixture->service->loadTree($ids['menu']);
        self::assertSame('Renamed', $tree->menu->name);
        self::assertSame('Start', $tree->items[0]->name->get('eng-GB'));
        self::assertSame($ids['about'], $tree->items[1]->id, 'matched by remote id');
        self::assertCount(2, $tree->items, 'what the file leaves out is removed');
    }

    public function testAFileWithoutItemsKeepsTheItemsOfTheMenu(): void
    {
        [$fixture, , $importer] = $this->environment();
        $ids = $fixture->menu('Main', 'main', 62);
        $remoteId = $fixture->service->loadMenu($ids['menu'])->remoteId;

        $report = $importer->import(['format' => 'masilia-menus/1', 'menus' => [['remote_id' => $remoteId, 'name' => 'Renamed']]]);

        self::assertSame(ImportAction::Updated, $report->outcomes[0]->action);
        self::assertCount(3, $fixture->service->loadTree($ids['menu'])->items);
        self::assertSame('Renamed', $fixture->service->loadMenu($ids['menu'])->name);
    }

    public function testAMenuIsFoundByTypeAndSiteWhenTheRemoteIdIsNew(): void
    {
        [$fixture, , $importer] = $this->environment();
        $ids = $fixture->menu('Main', 'main', 62);

        $report = $importer->import(['format' => 'masilia-menus/1', 'menus' => [['name' => 'Main', 'type' => 'main', 'remote_id' => 'from-elsewhere', 'root_location_remote_id' => 'home', 'items' => []]]]);

        self::assertSame(ImportAction::Updated, $report->outcomes[0]->action);
        self::assertSame($ids['menu'], $report->outcomes[0]->menuId);
        self::assertCount(1, $fixture->service->listMenus());
        self::assertSame([], $fixture->service->loadTree($ids['menu'])->items);
    }

    public function testAProblemHasItsPathInTheFile(): void
    {
        [$fixture, $exporter, $importer] = $this->environment();
        $fixture->menu('Main', 'main', 62);
        $file = $this->viaJson($exporter->export()->document);
        $file['menus'][0]['items'][1]['children'][0]['content'] = ['remote_id' => 'nowhere'];
        $file['menus'][0]['items'][0]['url'] = ['eng-GB' => 'javascript:alert(1)'];

        $report = $importer->import($file);

        self::assertSame(ImportAction::Failed, $report->outcomes[0]->action);
        self::assertTrue($report->failed());
        $problems = implode("\n", $report->outcomes[0]->problems);
        self::assertStringContainsString('menus.0.items.1.children.0.content: No content has the remote id "nowhere".', $problems);
    }

    public function testTheRulesOfTheServiceApplyToADryRunToo(): void
    {
        [$fixture, $exporter, $importer] = $this->environment();
        $fixture->menu('Main', 'main', 62);
        $file = $this->viaJson($exporter->export()->document);
        $file['menus'][0]['items'][0]['url'] = ['eng-GB' => 'javascript:alert(1)'];

        $report = $importer->import($file, true);

        self::assertSame(ImportAction::Failed, $report->outcomes[0]->action);
        self::assertStringContainsString('menus.0.items.0.url', $report->outcomes[0]->problems[0]);
    }

    public function testWithoutStrictTheOtherMenusAreImported(): void
    {
        [$fixture, , $importer] = $this->environment();

        $report = $importer->import(['format' => 'masilia-menus/1', 'menus' => [
            ['name' => 'Good', 'type' => 'good', 'items' => []],
            ['type' => 'bad'],
            ['name' => 'Also good', 'type' => 'also', 'items' => []],
        ]]);

        self::assertSame([ImportAction::Created, ImportAction::Failed, ImportAction::Created], array_map(static fn ($o) => $o->action, $report->outcomes));
        self::assertCount(2, $fixture->service->listMenus());
    }

    public function testStrictImportsNothingWhenOneMenuIsRefused(): void
    {
        [$fixture, , $importer] = $this->environment();

        $report = $importer->import(['format' => 'masilia-menus/1', 'menus' => [
            ['name' => 'Good', 'type' => 'good', 'items' => []],
            ['type' => 'bad'],
        ]], false, true);

        self::assertSame([ImportAction::Skipped, ImportAction::Failed], array_map(static fn ($o) => $o->action, $report->outcomes));
        self::assertSame([], $fixture->service->listMenus());
    }

    public function testStrictDoesNotCallAMenuThatIsAlreadyRightSkipped(): void
    {
        [$fixture, $exporter, $importer] = $this->environment();
        $fixture->menu('Main', 'main', null, 184, 12, 'site_group');
        $file = $this->viaJson($exporter->export()->document);
        $file['menus'][] = ['type' => 'bad'];

        $report = $importer->import($file, false, true);

        self::assertSame([ImportAction::Unchanged, ImportAction::Failed], array_map(static fn ($o) => $o->action, $report->outcomes));
    }

    public function testAMenuWhoseItemsAreRefusedByTheServiceIsNotLeftHalfMade(): void
    {
        [$fixture, , $importer] = $this->environment();

        $report = $importer->import(['format' => 'masilia-menus/1', 'menus' => [['name' => 'Main', 'type' => 'main', 'items' => [
            ['kind' => 'link', 'name' => 'Home', 'url' => '/'],
            ['kind' => 'link', 'name' => str_repeat('x', 300), 'url' => '/'],
        ]]]]);

        self::assertSame(ImportAction::Failed, $report->outcomes[0]->action);
        self::assertSame([], $fixture->service->listMenus());
    }

    public function testWhatIsNotAFileOfMenusIsRefused(): void
    {
        [, , $importer] = $this->environment();

        foreach ([[], ['format' => 'other/1', 'menus' => []], ['format' => 'masilia-menus/1'], ['format' => 'masilia-menus/1', 'menus' => ['a' => []]]] as $data) {
            try {
                $importer->import($data);
                self::fail('Accepted '.json_encode($data));
            } catch (InvalidMenu $e) {
                self::assertMatchesRegularExpression('/format|menus/', $e->problems[0]->path);
            }
        }
    }

    public function testAnImportWritesWhatTheMenuServiceWouldHaveAccepted(): void
    {
        [$fixture, , $importer] = $this->environment();

        $importer->import(['format' => 'masilia-menus/1', 'menus' => [['name' => 'Main', 'type' => 'main', 'items' => [
            ['remote_id' => 'a', 'kind' => 'link', 'name' => 'A', 'url' => '/a'],
        ]]]]);
        $tree = $fixture->service->loadTree($fixture->service->listMenus()[0]->id);

        self::assertSame('a', $tree->items[0]->remoteId);
        self::assertSame('A', $tree->items[0]->name->get('eng-GB'), 'a text for every language is given to each of them');
    }
}
