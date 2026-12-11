<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMenus\Migration;

use Kaliop\IbexaMigrationBundle\API\Exception\InvalidStepDefinitionException;
use Kaliop\IbexaMigrationBundle\API\Exception\MigrationBundleException;
use Kaliop\IbexaMigrationBundle\Core\Executor\RepositoryExecutor;
use Masilia\Contracts\IbexaMenus\Exception\DuplicateMenu;
use Masilia\Contracts\IbexaMenus\Exception\InvalidMenu;
use Masilia\Contracts\IbexaMenus\Exception\MenuNotFound;
use Masilia\Contracts\IbexaMenus\Exception\VersionConflict;
use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\Contracts\IbexaMenus\Value\Menu;
use Masilia\IbexaMenus\Exchange\ContentReferences;
use Masilia\IbexaMenus\Exchange\DocumentMapper;
use Masilia\IbexaMenus\Exchange\MenuDocument;
use Throwable;

/**
 * The step `type: menu` of the Kaliop migrations (kaliop:migration:migrate): create, load, update and delete a menu with its items, with
 * references. A menu is found by `match`: its id, its remote_id, or its type and its scope (or, for a menu of before
 * the scopes, its site: a root location, by id or remote id).
 *
 *   - type: menu
 *     mode: create
 *     name: Main menu
 *     menu_type: main                                # `type` is taken by the step
 *     scope: site_group                              # a site (siteaccess group), a siteaccess, or null for every site
 *                                                    # (a menu of before the scopes: root_location_remote_id | root_location_id)
 *     remote_id: imal-main-menu
 *     items:
 *       - { remote_id: home, kind: link, name: { eng-GB: Home, fre-FR: Accueil }, url: / }
 *       - { remote_id: about, kind: content, content: { remote_id: about-page }, children: [ … ] }
 *       - { kind: container, name: Tools, children: [ … ] }
 *     references:
 *       - { identifier: main_menu_id, attribute: id }
 *
 *   - type: menu
 *     mode: update
 *     match: { type: main, scope: site_group }      # or root_location_remote_id | root_location_id
 *     name: …                      # what is not written is left as it is
 *     items: [ … ]                 # replaces the items: those with the remote_id of an item of the menu are that item
 *
 * @internal
 */
final class MenuExecutor extends RepositoryExecutor
{
    /** @var list<string> */
    protected $supportedStepTypes = ['menu'];
    /** @var list<string> */
    protected $supportedActions = ['create', 'load', 'update', 'delete'];

    public function __construct(
        private readonly MenuService $menus,
        private readonly DocumentMapper $documents,
        private readonly ContentReferences $references,
    ) {
    }

    protected function create($step)
    {
        if (!isset($step->dsl['name'])) {
            throw new InvalidStepDefinitionException("The 'name' key is missing in a menu creation definition");
        }
        $document = $this->document($step);

        try {
            $items = $this->documents->items($document);
            $menu = $this->menus->createMenu($this->documents->header($document));
            if ($document->items !== null) {
                try {
                    $tree = $this->menus->loadTree($menu->id);
                    $this->menus->saveTree($menu->id, $items, $tree->version);
                } catch (Throwable $e) {
                    // A migration that fails leaves no half-made menu behind.
                    $this->menus->deleteMenu($menu->id);

                    throw $e;
                }
            }
            $menu = $this->menus->loadMenu($menu->id);
        } catch (InvalidMenu|DuplicateMenu|MenuNotFound|VersionConflict $e) {
            throw new MigrationBundleException($e->getMessage(), 0, $e);
        }

        $this->setReferences($menu, $step);

        return $menu;
    }

    protected function load($step)
    {
        $menu = $this->matchOne('load', $step);
        $this->setReferences($menu, $step);

        return $menu;
    }

    protected function update($step)
    {
        $menu = $this->matchOne('update', $step);
        $document = $this->document($step);

        try {
            $tree = $this->menus->loadTree($menu->id);
            $this->menus->saveTree($menu->id, $this->documents->items($document, $tree), $tree->version, $this->documents->header($document, $menu));
            $menu = $this->menus->loadMenu($menu->id);
        } catch (InvalidMenu|DuplicateMenu|MenuNotFound|VersionConflict $e) {
            throw new MigrationBundleException($e->getMessage(), 0, $e);
        }

        $this->setReferences($menu, $step);

        return $menu;
    }

    protected function delete($step)
    {
        $menu = $this->matchOne('delete', $step);
        $this->setReferences($menu, $step);

        try {
            $this->menus->deleteMenu($menu->id);
        } catch (MenuNotFound $e) {
            throw new MigrationBundleException($e->getMessage(), 0, $e);
        }

        return $menu;
    }

    /** What the step writes of the menu, with its references resolved. */
    private function document($step): MenuDocument
    {
        $data = [];
        foreach (['name', 'remote_id', 'scope', 'root_location_id', 'root_location_remote_id'] as $key) {
            if (\array_key_exists($key, $step->dsl)) {
                $data[$key] = $this->resolveReference($step->dsl[$key]);
            }
        }
        // `type` is the type of the step: the type of the menu is `menu_type`.
        if (\array_key_exists('menu_type', $step->dsl)) {
            $data['type'] = $this->resolveReference($step->dsl['menu_type']);
        }
        if (\array_key_exists('items', $step->dsl)) {
            $data['items'] = $this->resolveReferencesRecursively($step->dsl['items']);
        }

        return MenuDocument::fromArray($data);
    }

    /** The menu a step points at: exactly one. */
    private function matchOne(string $action, $step): Menu
    {
        if (!isset($step->dsl['match']) || !\is_array($step->dsl['match'])) {
            throw new InvalidStepDefinitionException("A match condition is required to $action a menu: id, remote_id, or type and scope / root_location_id / root_location_remote_id");
        }
        /** @var array<string, mixed> $match */
        $match = $this->resolveReferencesRecursively($step->dsl['match']);

        try {
            if (isset($match['id'])) {
                return $this->menus->loadMenu((int) $match['id']);
            }
            if (isset($match['remote_id'])) {
                return $this->menus->loadMenuByRemoteId((string) $match['remote_id']);
            }
            if (isset($match['type']) && \array_key_exists('scope', $match)) {
                $found = $this->menus->findMenuForScope((string) $match['type'], $match['scope'] === null ? null : (string) $match['scope']);
                if ($found === null) {
                    throw new MigrationBundleException("No menu matches the match of the step to $action: type '{$match['type']}' and that scope");
                }

                return $found;
            }
            if (isset($match['type']) && (isset($match['root_location_id']) || isset($match['root_location_remote_id']))) {
                $root = isset($match['root_location_id']) ? (int) $match['root_location_id'] : $this->references->locationId((string) $match['root_location_remote_id']);
                $found = $root === null ? null : $this->menus->findMenu((string) $match['type'], $root);
                if ($found === null) {
                    throw new MigrationBundleException("No menu matches the match of the step to $action: type '{$match['type']}' and that site root");
                }

                return $found;
            }
        } catch (MenuNotFound $e) {
            throw new MigrationBundleException("No menu matches the match of the step to $action: ".$e->getMessage(), 0, $e);
        }

        throw new InvalidStepDefinitionException("The match of the step to $action needs an id, a remote_id, or a type with root_location_id / root_location_remote_id");
    }

    protected function getReferencesValues($object, array $referencesDefinitions, $step)
    {
        $refs = [];
        foreach ($referencesDefinitions as $key => $reference) {
            $reference = $this->parseReferenceDefinition($key, $reference);
            $refs[$reference['identifier']] = match ($reference['attribute']) {
                'id', 'menu_id' => $object->id,
                'remote_id' => $object->remoteId,
                'name' => $object->name,
                'type', 'menu_type' => $object->type,
                'scope' => $object->scope,
                'root_location_id' => $object->rootLocationId,
                'item_count', 'count' => $object->itemCount,
                default => throw new InvalidStepDefinitionException('The menu step does not support setting references for attribute '.$reference['attribute']),
            };
        }

        return $refs;
    }
}
