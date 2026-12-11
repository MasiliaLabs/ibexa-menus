# Upgrade guide

What to change in your project when you move to a version that breaks something. The full list of changes is in the [CHANGELOG](CHANGELOG.md).

## From 0.1 to 0.2

```bash
composer update masilia/ibexa-menus
php bin/console doctrine:migrations:migrate
php bin/console masilia:menus:check --fix      # gives each menu its site (the siteaccess group that has its root)
php bin/console cache:clear && php bin/console cache:pool:clear cache.redis
yarn ibexa-generate-tsconfig && php bin/console bazinga:js-translation:dump public/assets --merge-domains && php bin/console ibexa:encore:compile
```

- **Migrations** (idempotent): the column `scope` and the unique key (`type`, `scope`) (the key (`type`, `root_location_id`) goes), `menu_manager_menu_item.name` becomes `TEXT`, and the table `menu_manager_menu_revision`. Until `check --fix` runs, the menus work by root as before; one whose root matches no site, or several, is reported and stays that way.
- **Policies**: the new `masilia_menu/place` is allowed wherever `manage` is (it is implied in code: no role changes). Roles can now be limited by **SiteAccess** on the three policies; an unlimited role behaves as before. A role limited this way sees fewer menus.
- **Documents and migrations**: a menu has a `scope` (a siteaccess group, a siteaccess, or none for every site) in the export files and in the Kaliop step (`scope:`, `match: {type, scope}`); a file with only a `root` still imports, as a menu without a site.
- **Templates**: `masilia_menu(type)` now follows the scopes: a menu for one siteaccess replaces the menu of its site there. `masilia_menu(type, root, current)` has a third argument, and items have `isCurrent` and the extra `inTrail` (themes that mark the active page by address can use them).
- **Code**: `MenuResolver::resolveCurrent(type)`, `MenuService::findMenuForScope()`; `Menu::$scope` and `MenuDraft::$scope` are new last arguments. A class that implements `MenuService`, `MenuResolver` or `ContentTree` gets new methods (and `ResolverContext`, which is internal, gained `rootLocationId()`).
- Addresses starting with `//` or `/\` are refused (check lists the stored ones).
- **Admin**: the root picker of a menu is replaced by a **Site** dropdown; rebuild the admin as above. `masilia_ibexa_menus.system.*.history_size` (default 20) and `content_tree.hidden_content_types` are new settings.

## From `novactive/ezmenumanagerbundle` 4.x to 0.1 (`masilia/ibexa-menus`)

`masilia/ibexa-menus` replaces the Novactive bundle (it declares a `conflict` with it). **Your data stays**: the tables `menu_manager_menu` and `menu_manager_menu_item` keep their names, the items keep their type, and the field type `menuitem` keeps its identifier and its stored format, so a content type with a `menuitem` field needs no change and the menus of your sites are the same after the move.

### 1. Before: check your data

The migrations stop, and change nothing, when the data would break the new constraints. Run these on the production database (or a recent dump); every count must be `0`, otherwise fix the rows first (the migration prints the ids when it refuses):

```sql
SELECT 'menu duplicate remote_id', COUNT(*) FROM (SELECT remote_id FROM menu_manager_menu WHERE remote_id IS NOT NULL GROUP BY remote_id HAVING COUNT(*) > 1) a
UNION ALL SELECT 'item duplicate remote_id', COUNT(*) FROM (SELECT remote_id FROM menu_manager_menu_item WHERE remote_id IS NOT NULL GROUP BY remote_id HAVING COUNT(*) > 1) a
UNION ALL SELECT 'menu duplicate (type, root)', COUNT(*) FROM (SELECT type, root_location_id FROM menu_manager_menu WHERE type IS NOT NULL AND root_location_id IS NOT NULL GROUP BY type, root_location_id HAVING COUNT(*) > 1) a
UNION ALL SELECT 'item without a menu', COUNT(*) FROM menu_manager_menu_item WHERE menu_id IS NULL
UNION ALL SELECT 'unknown kind of item', COUNT(*) FROM menu_manager_menu_item WHERE type NOT IN ('menuitem', 'contentmenuitem', 'containermenuitem')
UNION ALL SELECT 'page item with another address than content:<id>', COUNT(*) FROM menu_manager_menu_item WHERE type = 'contentmenuitem' AND (url IS NULL OR url NOT REGEXP '^content:[0-9]+$')
UNION ALL SELECT 'menu_manager policies', COUNT(*) FROM ibexa_policy WHERE module_name = 'menu_manager';
```

The last count is only information: the policies are renamed by the migration (step 5). Back up `menu_manager_menu`, `menu_manager_menu_item`, `ibexa_policy*` and `doctrine_migration_versions`.

### 2. Composer

```bash
composer remove novactive/ezmenumanagerbundle      # and the repositories entry of your fork, if you had one
composer require masilia/ibexa-menus
```

`masilia/ibexa-admin-kit` is installed with it (the admin is built on it). Replace `Novactive\EzMenuManagerBundle\EzMenuManagerBundle` in `config/bundles.php` by `Masilia\Bundle\IbexaMenus\MasiliaIbexaMenusBundle` (Symfony Flex does it with the Masilia recipes).

### 3. Routes

Remove the import of the old controllers and import the new routes:

```yaml
# config/routes.yaml: remove
novactive.menu_manager:
    resource: "@EzMenuManagerBundle/Controller/"

# config/routes/masilia_ibexa_menus.yaml: add
masilia_ibexa_menus:
    resource: '@MasiliaIbexaMenusBundle/Resources/config/routes.yaml'
```

The admin pages are now `/menus` and `/menus/{id}` (they were under `/menu-manager/admin`), and the front preview page `/menu-manager/view/{menu}` is gone: nothing redirects the old URLs.

### 4. Configuration

The key `nova_menu_manager.*.menu_types` becomes a siteaccess-aware setting of the bundle:

```yaml
# before (config/packages/project/parameters.yaml)
parameters:
    nova_menu_manager.default.menu_types:
        main: menu.type.main

# after (config/packages/masilia_ibexa_menus.yaml)
masilia_ibexa_menus:
    system:
        default:
            menu_types:
                main: menu.type.main
            cache_ttl: 86400      # new: seconds a built menu is cached
```

The labels are translation keys of the domain `masilia_ibexa_menus`: add yours there (`translations/masilia_ibexa_menus.en.yaml`), or write the label itself. The package ships `menu.type.main`, `menu.type.footer` and `menu.type.footer_bottom`.

### 5. Database

```bash
php bin/console doctrine:migrations:migrate
php bin/console cache:clear
php bin/console cache:pool:clear cache.redis      # Ibexa 5: cache:clear does not empty the persistence cache
```

Three idempotent migrations run (the first only creates the tables on a fresh install). They add the column `content_id` (and fill it from the address `content:<id>` of each page item), the indexes and unique keys, make `menu_id` required, and rename the policies:

| Before | After |
| --- | --- |
| `menu_manager/list`, `menu_manager/view` | `masilia_menu/view` |
| `menu_manager/new`, `menu_manager/edit`, `menu_manager/delete` | `masilia_menu/manage` |
| `menu_manager/*` | `masilia_menu/*` |

Roles that had both a read and a write policy end up with one of each, without duplicates. The address `content:<id>` is still written next to `content_id`, so the Novactive bundle can read what the new package writes (see the rollback below).

Then `php bin/console masilia:menus:check` must say "consistent", and `masilia:menus:export` can save the menus to a file.

### 6. Templates and code

- `ezmenumanager_menu_jstree()` and `ezmenumanager_breadcrumb()` are removed (the admin tree is no longer jsTree, and the breadcrumb is not part of the package). Use `masilia_menu('main')` to read a menu in a template.
- `Novactive\EzMenuManager\Service\MenuBuilder` is replaced by `Masilia\Contracts\IbexaMenus\MenuResolver` (the menu as it is shown to the current user) and, for writing, `Masilia\Contracts\IbexaMenus\MenuService`. With `masilia/ibexa-blocks` the layout needs no change: it reads its menus from the new package on its own.
- The service tag `ezmenumanager.menuitemtype` is removed: the three kinds of item (link, page, group) are fixed.
- The entity classes are internal to the package: read and write through `MenuService`, never the tables.
- What a menu item looks like to a template changed a little: the children are keyed `item-<id>` (two pages that point at the same content are both kept now: before, the second hid the first), and the `target` of a link is its link attribute `target` (add `target="…" rel="noopener"` to your menu templates to honour it).
- A page that is hidden, unpublished, trashed or that the visitor cannot read is left out of the menu, with what is under it.

### 7. Admin

Rebuild the admin (`yarn ibexa-generate-tsconfig`, `bazinga:js-translation:dump public/assets --merge-domains`, `ibexa:encore:compile`) and hard-reload the browser. Give the roles that managed menus `masilia_menu/manage` if the renaming of the policies did not cover them.

### Rolling back

```bash
php bin/console doctrine:migrations:execute --down 'Masilia\Bundle\IbexaMenus\Migrations\Version20261206000200' -n
```

then redeploy the previous version (with the Novactive bundle) and clear the caches. The additions to the schema (`content_id`, the indexes) do not bother the old bundle, and what the new package wrote stays readable by it: the same kinds of item, the address `content:<id>`, names as JSON by language, and field values with the original keys.
