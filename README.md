# masilia/ibexa-menus

The menus of an Ibexa DXP 5 site (header, footer, mobile…), managed in the admin and rendered as [KnpMenu](https://github.com/KnpLabs/KnpMenu).

It replaces `novactive/ezmenumanagerbundle` and keeps what a project already has: the tables `menu_manager_menu` and `menu_manager_menu_item`, and the field type `menuitem` (so the menus and the "put this page in a menu" field of an existing site carry over).

## Features

- **An admin editor** (Admin > Content > Menus), built with `masilia/ibexa-admin-kit`: the list of menus with search, filters and bulk delete; a content tree of the site on the left, from which the pages that can go in a menu are dragged into the tree of the menu in the middle (and items are dragged inside it; the row menu does the same moves with the keyboard), and a panel for the selected item: a name and an address **per language**, the target, shown or not, and a page picked with the content browser of Ibexa. Two people editing the same menu cannot overwrite each other: the second one is told to reload.
- **Three kinds of item**: a *link* (a path, an anchor, `http(s)`, `mailto:` or `tel:`), a *page* of the site (its name and address follow the content, a name per language can replace it) and a *group* (a heading with children).
- **The field type `menuitem`**: add it to a content type and the editor of a page ticks, in the content form, the menus it appears in, and drags the page to its place in the tree of each of them. The menus are kept in step when the content is published, and cleaned up when it is deleted.
- **Rendered as KnpMenu, cached the Ibexa way**: the menu of a site is built as the visitor (what they cannot read is left out; hidden, unpublished and trashed content too) and cached with the tags of Ibexa, so a renamed, moved, hidden or deleted page changes the menu at once. With `ibexa/http-cache`, the pages that show a menu are purged too.
- **An API of its own**: `Masilia\Contracts\IbexaMenus\MenuService` creates, reads and saves menus (a whole tree at once, checked against the version that was read) for your code, the admin, the console and the assistant alike.
- **Migrations and files**: a `menu` step for the Kaliop migrations, and `masilia:menus:export` / `import` / `check` commands.
- **The assistant** (with `masilia/ibexa-ai`): six `menu.*` capabilities, with an approval card for changes.
- **`masilia/ibexa-blocks`**: the header and footer menus of a layout are given by this package when it is installed.

## Requirements

- PHP 8.3 or 8.4
- Ibexa DXP 5.0 (`ibexa/core`, `ibexa/admin-ui`), with `doctrine/orm` and `doctrine/doctrine-migrations-bundle`
- MySQL or MariaDB
- `masilia/ibexa-admin-kit` (the components of the admin), with Node.js and Yarn to build the admin assets
- Optional: `masilia/ibexa-ai` (assistant), `masilia/ibexa-blocks` (layout menus), `mrk-te/ibexa-migration-bundle2` (Kaliop step), `ibexa/http-cache` (purge of the pages)

## Installation

```bash
composer require masilia/ibexa-menus
```

A project that has `novactive/ezmenumanagerbundle` follows [UPGRADE.md](UPGRADE.md) instead: the package replaces it (it conflicts with it), and its tables and menus stay.

1. Enable the bundle in `config/bundles.php` (Symfony Flex does it):

   ```php
   Masilia\Bundle\IbexaMenus\MasiliaIbexaMenusBundle::class => ['all' => true],
   ```

2. Import the routes (`config/routes/masilia_ibexa_menus.yaml`):

   ```yaml
   masilia_ibexa_menus:
       resource: '@MasiliaIbexaMenusBundle/Resources/config/routes.yaml'
   ```

3. Say which types of menu your sites have (`config/packages/masilia_ibexa_menus.yaml`; the value is a label or a translation key of the domain `masilia_ibexa_menus`):

   ```yaml
   masilia_ibexa_menus:
       system:
           default:
               menu_types:
                   main: menu.type.main
                   footer: menu.type.footer
   ```

4. Create the tables and build the admin assets:

   ```bash
   php bin/console doctrine:migrations:migrate
   php bin/console cache:clear
   yarn add @headless-tree/core@^1.8 @headless-tree/react@^1.8
   yarn ibexa-generate-tsconfig
   php bin/console bazinga:js-translation:dump public/assets --merge-domains
   php bin/console ibexa:encore:compile
   ```

   The trees of the admin are drawn with [Headless Tree](https://headless-tree.lukasbach.com/) (MIT, no dependencies): without the `yarn add` the build of the admin fails. Inside DDEV, prefix the commands with `ddev exec`. `MasiliaIbexaAdminKitBundle` must be enabled too. On Ibexa 5 `cache:clear` does not empty the persistence cache: also run `php bin/console cache:pool:clear cache.redis` (or the pool you use).

5. Give a role the policies `masilia_menu / view` (see the menus) and `masilia_menu / manage` (change them). The Administrator role has them.

### With Symfony Flex

The Masilia recipes do steps 1 and 2 for you. Add their endpoint once to the `composer.json` of your project, after the one of Ibexa:

```json
"extra": {
    "symfony": {
        "endpoint": [
            "https://api.github.com/repos/ibexa/recipes/contents/index.json?ref=flex/main",
            "https://api.github.com/repos/MasiliaLabs/recipes/contents/index.json?ref=flex/main",
            "flex://defaults"
        ]
    }
}
```

Then `composer require masilia/ibexa-menus` enables the bundle and writes the route import and `config/packages/masilia_ibexa_menus.yaml`. What is left is yours: the migration, the admin build and the policies; the recipe prints these steps.

## Usage

### In the admin

Open **Admin > Content > Menus**. Create a menu (a name, a type, and the root of the site it belongs to; leave the root empty for a menu that every site shows), then open it. On the left, **Pages of the site** lists the content of the site from its root, one level at a time: the pages whose content type has a `menuitem` field can be dragged (a folder is there to walk down to them). Drop a page in the menu tree between two items, on an item to put it under it, or in an empty menu; a page that the menu already has is marked "In this menu" (it can still be added again). You can also add a link, a group or a page chosen with the content browser, drag items inside the tree (to the right or the left, under the last item of a group, to choose the level), or use the row menu (up, down, put under the item above, take out of its parent), which does the same with the keyboard or on a touch screen: the drag itself needs a mouse. Choose an item to edit its texts per language, and **Save**. A page that is hidden or no longer published is marked on its row; the front leaves it out until it is back.

### In a template

```twig
{% set menu = masilia_menu('main') %}
{% if menu %}
    <ul>
        {% for item in menu.children %}
            <li><a href="{{ item.uri }}"{% if item.linkAttribute('target') %} target="{{ item.linkAttribute('target') }}" rel="noopener"{% endif %}>{{ item.label }}</a>
                {% if item.hasChildren %}…{% endif %}</li>
        {% endfor %}
    </ul>
{% endif %}
```

`masilia_menu(type, root?)` gives the menu of that type for the site of the request (or for the root location you pass), as a KnpMenu item, or `null` when there is none. A *group* has a `label` and children and no link; a *page* item has the extras `contentId`, `locationId` and `locationRemoteId`. With `masilia/ibexa-blocks`, the layout of a theme reads its menus from here without a template of yours.

### The field type `menuitem`

Add a field of type **Menu item** to a content type (it has no settings). In the form of a content, tick the menus the page belongs to: each shows its tree, with the page as a node ("This page" while it is being created) that you drag to the place it should have, or move with its row menu. Notes:

- The menus are set in the **main language** of the content; in a translation the field is read-only.
- Unticking a menu removes the item only if the previous version of the content had it: a publish never removes an item that the form did not show.
- Deleting the content (or emptying the trash) removes its items; sending it to the trash keeps them.
- The field is not searchable and has no storage of its own: the menus hold the truth.

### Configuration

```yaml
masilia_ibexa_menus:
    blocks_menu_provider: true      # give the menus of the layout of masilia/ibexa-blocks (when installed)
    system:                         # a siteaccess or a siteaccess group
        default:
            menu_types:             # identifier => label or translation key
                main: menu.type.main
            cache_ttl: 86400        # seconds a built menu is cached; Ibexa empties it earlier when a content changes (0: no cache)
```

### From the console

```bash
# Write the menus to a file (masilia-menus/1): sites and pages are named by remote id, so the file works on another environment
php bin/console masilia:menus:export [--menu <id|remote-id>]… [-o menus.json]

# Create or update the menus of a file; --dry-run says what would change; --strict refuses the whole file if one menu cannot be imported
php bin/console masilia:menus:import menus.json [--dry-run] [--strict]

# Check the stored items (content ids, contents that are gone, old plain-text names); --fix repairs content_id
php bin/console masilia:menus:check [--fix]
```

An import matches a menu by `remote_id`, then by type and site, and replaces its items (an item that has the `remote_id` of an existing item is that item). Importing the file you just exported changes nothing.

### Kaliop migrations

With `mrk-te/ibexa-migration-bundle2` installed, the step `menu` (modes `create`, `load`, `update`, `delete`) writes menus from a migration; references are supported (`id`, `remote_id`, `name`, `type`, `root_location_id`, `item_count`):

```yaml
-
    type: menu
    mode: create
    name: Main menu
    menu_type: main                       # `type` is the type of the step
    root_location_remote_id: my_home      # or root_location_id; leave out for every site
    remote_id: main-menu
    items:
        - { remote_id: home, kind: link, name: { eng-GB: Home, fre-FR: Accueil }, url: / }
        - { remote_id: about, kind: content, content: { remote_id: about_page } }
        - kind: container
          name: Tools
          children:
              - { kind: link, name: Mail, url: 'mailto:contact@example.org', target: _blank }
    references:
        - { identifier: main_menu_id, attribute: id }
-
    type: menu
    mode: update
    match: { type: main, root_location_remote_id: my_home }   # or { id: … } or { remote_id: … }
    name: Main menu (new name)            # what is not written is left as it is; `items` replaces the items
```

### The assistant

With `masilia/ibexa-ai`, the assistant gets six capabilities (nothing to configure):

| Capability | Risk | What it does |
| --- | --- | --- |
| `menu.list` | read | Lists the menus (id, name, type, site, number of items) |
| `menu.tree` | read | Gives the items of a menu, nested, with their ids and what the pages are |
| `menu.add_items` | write | Adds links, groups or pages, at the top or under an item, at a position |
| `menu.update_item` | write | Changes the name, address, target, visibility or page of an item, per language |
| `menu.move_item` | write | Moves an item with what is under it |
| `menu.remove_items` | destructive | Removes items (with their children, or keeping them) |

A change shows what changes where, as before and after, on an approval card; a menu that someone else changed since it was read is refused, never overwritten. Reads need the policy `masilia_menu/view`, changes `masilia_menu/manage`.

## In code

Read and write through `Masilia\Contracts\IbexaMenus\MenuService` (`listMenus`, `loadMenu`, `findMenu`, `createMenu`, `deleteMenu`, `loadTree`, `saveTree`), never the tables. `saveTree()` takes the whole tree and the version it was read at (`MenuTree::$version`) and throws `VersionConflict` when the menu changed meanwhile and `InvalidMenu` (with a path for each problem) when the tree is not allowed. `Masilia\Contracts\IbexaMenus\MenuResolver` gives the menu as it is shown to the current user.

## The API of the admin

The editor speaks JSON on `/api/masilia/menus` (the admin siteaccesses only; a write needs the CSRF token of the page in `X-CSRF-Token`): `GET` the list, `GET /{id}` the tree and its `version`, `POST` a menu, `PUT /{id}` a tree (answers `409` with a `version_conflict` or `duplicate_menu` error, `422` with the problems and their paths), `DELETE /{id}`. It is the interface of the admin page: use the service above from your code.

## Tests

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse --memory-limit=2G
# the scripts of the admin (from src/bundle/Resources/public/admin, with MASILIA_ADMIN_KIT set)
node --experimental-strip-types --import ./test-hooks/register.mjs --test menus/*.test.ts field/*.test.ts
```

## Stay informed

New versions are announced as **GitHub releases**, with their notes taken from the [CHANGELOG](CHANGELOG.md):

- **On GitHub**: *Watch* this repository, *Custom*, *Releases*, to be notified of each release; or follow the feed `https://github.com/MasiliaLabs/ibexa-menus/releases.atom` in your reader.
- **In your project**: `composer outdated "masilia/*"` lists what is behind. To be told by a pull request, let Dependabot (or Renovate) watch the Masilia packages:

  ```yaml
  # .github/dependabot.yml
  version: 2
  updates:
    - package-ecosystem: composer
      directory: /
      schedule: { interval: weekly }
      allow:
        - dependency-name: "masilia/*"
  ```

- **Before updating**: the CHANGELOG says what changes; a change that breaks something is marked **Breaking** and explained in `UPGRADE.md` when there is one. Before 1.0, a minor version (`0.x`) may contain breaking changes: read the notes of the versions you skip. Security problems are announced as GitHub security advisories (see [SECURITY.md](SECURITY.md)).

## Support

[GitHub issues](https://github.com/MasiliaLabs/ibexa-menus/issues). Moving from the Novactive bundle: [UPGRADE.md](UPGRADE.md). Security: see [SECURITY.md](SECURITY.md). Contributions: see [CONTRIBUTING.md](CONTRIBUTING.md).

## License

MIT
