---
name: masilia-ibexa-menus
description: Manage the menus of an Ibexa 5 site with masilia/ibexa-menus (replaces novactive/ezmenumanagerbundle - header, footer and other navigation edited in the admin as a drag-and-drop tree, per-language names, page picker, field type menuitem to put a page in a menu from its content form, KnpMenu rendering with `masilia_menu()` in Twig, Kaliop `menu` step, `masilia:menus:export/import/check`, assistant capabilities menu.list / menu.tree / menu.add_items / menu.update_item / menu.move_item / menu.remove_items). Use whenever the user talks about site menus, navigation, header/footer links, a page missing from a menu or shown twice, the menu manager, the `menuitem` field, `menu_manager_*` tables, `masilia_menu` policies, moving from the Novactive menu bundle, or masilia/ibexa-menus, even without the package name.
---

# masilia/ibexa-menus

The menus live in the tables `menu_manager_menu` (a name, a `type` such as `main`, and a **scope**: a siteaccess group = a site, one siteaccess, or NULL for every site; the root location is derived from the scope and kept in `root_location_id`; a menu from before the scopes has a root and no scope until `masilia:menus:check --fix`) and `menu_manager_menu_item` (a tree: link, page = content, or group = container). The tables and the field type `menuitem` keep the names of the Novactive bundle that this package replaces. All code goes through `Masilia\Contracts\IbexaMenus\MenuService` (write: a whole tree, with the version it was read at) and `MenuResolver` (read: the menu as the current user sees it); never write the tables.

## Install
`composer require masilia/ibexa-menus`; enable `MasiliaIbexaMenusBundle` (Flex does it); import `@MasiliaIbexaMenusBundle/Resources/config/routes.yaml`; set the types in `masilia_ibexa_menus.system.default.menu_types` (identifier => label or key of the domain `masilia_ibexa_menus`); `doctrine:migrations:migrate`; `cache:clear` **and** `cache:pool:clear cache.redis`; `yarn add @headless-tree/core@^1.8 @headless-tree/react@^1.8` (the trees of the admin; the build fails without them); `yarn ibexa-generate-tsconfig`; `bazinga:js-translation:dump public/assets --merge-domains`; `ibexa:encore:compile`; give a role `masilia_menu/view`, `manage` and `place` (each can be limited by SiteAccess); after the migration run `masilia:menus:check --fix`. Needs `MasiliaIbexaAdminKitBundle`. Inside DDEV prefix with `ddev exec`. From the Novactive bundle: follow `UPGRADE.md` (it conflicts with it; run its SQL preflight on prod first).

## Everyday work
- Admin > Content > **Menus** (`/menus`): list, create (name, type, site root), editor: left, the content tree of the site (only pages whose type has a `menuitem` field are draggable; `GET /api/masilia/menus/content-tree`), middle, the menu tree (drop a page between items, on an item, or in an empty menu; the row menu does the same moves without a mouse), right, the panel of the item. Two editors on one menu: the second to save is told to reload, nothing is overwritten.
- In a template: `masilia_menu('main')` (type, optional root location id, optional current location) gives a KnpMenu item for the siteaccess of the request (its siteaccess's menu, else its site's, else every site's), or null; `item.isCurrent` and `item.extra('inTrail')` mark the active page. Items have `uri`, `label`, `children`, `hasChildren`, `linkAttribute('target')`; a page item has the extras `contentId`, `locationId`, `locationRemoteId`. With `masilia/ibexa-blocks` the layout reads its menus from here itself.
- Put a page in a menu: add the field type **Menu item** to its content type; the content form lets the editor tick menus and drag the page's node to its place in each menu's tree. Set in the main language only (read-only in a translation). Unticking removes the item only if the previous version had it. Delete removes the items; trash keeps them.
- Files: `masilia:menus:export [--menu id|remote-id]… [-o file]` (sites and pages by remote id), `masilia:menus:import file [--dry-run] [--strict]` (match by `remote_id`, then type + site; replaces the items), `masilia:menus:check [--fix]` (content_id vs address, vanished contents, old plain-text names; plain-text names are only information).
- Migrations (Kaliop): step `type: menu`, `mode: create|load|update|delete`, `menu_type:` (not `type:`), `root_location_remote_id`, `items:` (`remote_id`, `kind: link|content|container`, `name`/`url` as a string or per language, `content: {remote_id}`, `target`, `active`, `children`), `match:` by id, remote_id or `{type, root_location_(remote_)id}`. References: `id`, `remote_id`, `name`, `type`, `root_location_id`, `item_count`.
- Search a page by name above the content tree, **Export** a menu, **History** (last `history_size` saves, Restore), a banner for items whose page is gone or hidden. Policies: `view` reads, `manage` changes, `place` puts a page in a menu from its form (`manage` implies it); a SiteAccess limitation restricts them to the menus of one site.
- Assistant (needs `masilia/ibexa-ai`): `menu.list`, `menu.tree` (read; give the item ids), `menu.add_items`, `menu.update_item`, `menu.move_item` (write), `menu.remove_items` (destructive, `keep_children`). Always `menu.tree` first. A menu changed meanwhile is refused: read it again.

## Rules
- A link address is a path, `#anchor`, `http(s)://`, `mailto:` or `tel:`; target `_self` or `_blank`; a name encoded as JSON must fit 255 characters. A group has no address, a page item has no own address.
- A page that is hidden, unpublished, trashed or unreadable by the visitor is left out of the menu (with what is under it); the editor marks it on its row.
- A menu is unique by (type, scope) (a legacy menu without a scope: by (type, root)). Cache: `cache_ttl` (default 86400, 0 = none); Ibexa's own tags empty it when a content changes; with `ibexa/http-cache` the pages are purged too.
- Not in scope: custom item kinds, a front preview page, a breadcrumb function.

## Troubleshooting
- A menu is empty on the front: `masilia:menus:check`; `debug:container 'Masilia\Contracts\IbexaBlocks\MenuProvider'` must show `BlocksMenuProvider` (the Null provider shows nothing); the menu's type and root must match the site (`masilia:menus:export --menu <id>`).
- A change does not show: `cache:pool:clear cache.redis` (Ibexa 5 `cache:clear` does not empty it); with Varnish, the purge needs `ibexa/http-cache`.
- An item shows twice: two items with the same page (data, not a bug): remove one in the editor.
- `masilia:menus:check` says content_id is empty or different: `--fix` copies the address `content:<id>` into it.
- Unticking a menu in a page does not remove an item that the menu editor added after the page's last version: publish the page once with it ticked, then untick.
- The migration refuses: it lists the duplicate or malformed rows and changes nothing; fix them, run again.
Never type the user's passwords or API keys on their behalf.
