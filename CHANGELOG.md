# Changelog

All notable changes to `masilia/ibexa-menus` are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/) (before 1.0, a minor version may contain breaking changes).

## [Unreleased]

## [0.2.2] - 2026-12-18

### Changed
- The menu list looks like the admin's own lists: creating a menu is a button of the context menu (top right of the page), and deleting the selected menus is a quiet button with a trash icon in the table header, disabled until a menu is ticked.

## [0.2.1] - 2026-12-15

### Added
- The layout of `masilia/ibexa-blocks` 0.15 gets its menus from the **siteaccess** that serves the request (`BlocksCurrentPageMenuProvider`), not from the root of the site, and the header marks the page that is shown (`current`) and the items above it (`inTrail`), and a link whose address is the page shown (a path on the site: no query, no closing slash, never an address with a host). With an older `ibexa-blocks` nothing changes.
- **Languages follow the siteaccess.** A menu is written in the languages of the siteaccesses of its scope (a siteaccess, a site, every site): the editor offers those, plus the languages in which an item already has a text; a text meant for every language is written under them. The scope choices of the admin API carry their `languages`, and a loaded menu its own.
- A link or a group with no name in the language of a siteaccess that shows the menu (so that it is not shown there) is flagged in the editor (*Not translated*, with the siteaccesses) and listed, for information, by `masilia:menus:check`.

### Changed
- The **active trail** follows the menu tree: `inTrail` marks the parents of the current item in the menu (and the item itself), no longer every item whose page is above the page on the site, so a "Home" item with no children is not in the trail of the other pages. A page that the menu does not list puts the nearest item above it that has children in the trail.

## [0.2.0] - 2026-12-11

### Added
- **Scopes**: a menu belongs to a siteaccess group (a site), a siteaccess, or every site; `masilia_menu(type)` takes the most specific (siteaccess, then site, then every site). `MenuResolver::resolveCurrent()`, `MenuService::findMenuForScope()`, `Menu::$scope`, `MenuDraft::$scope`; `scope` in the export documents and in the Kaliop step; the admin picks a **Site**. `masilia:menus:check --fix` gives the existing menus their site.
- **Permissions per site**: the policy `masilia_menu/place` (putting a page in a menu from its content form; `manage` implies it) and Ibexa's **SiteAccess** limitation on `view`, `manage` and `place`. Applied by the admin API, the editor (per-menu read-only), the field `menuitem` (also when publishing), and the assistant capabilities.
- **History**: the last `history_size` saves of a menu (default 20, 0 = off) with who and what changed, and **Restore**. Table `menu_manager_menu_revision`.
- **Active trail**: `item.isCurrent` and the extra `inTrail`; `masilia_menu(type, root?, current?)`.
- Editor: search in the content tree, a banner for items whose page is gone or hidden, an **Export** button, the setting `content_tree.hidden_content_types`.
- Tests on MariaDB (migrations from a Novactive-shaped database, locks, history), a `tsc` job in CI, and a local Playwright suite (`tests/e2e`).

### Changed
- **Breaking** (only for code that implements the contracts or the internal ports, not for users of the services): `MenuService` has `findMenuForScope()`, `MenuResolver` has `resolveCurrent()`, `Menu` and `MenuDraft` have a `scope`, `ContentTree` has `search()`, and `ResolverContext` (internal) has `rootLocationId()`. A menu made for a root keeps working until `masilia:menus:check --fix` gives it its site. See [UPGRADE.md](UPGRADE.md).
- A save locks the row of the menu: two editors can no longer overwrite each other between the version check and the write.
- Fewer queries: items are counted without being loaded, the names of the pages of a menu are read in one batch, and the field loads the tree of a menu when it is ticked (it no longer ships every tree in every content form).
- `menu_manager_menu_item.name` is a `TEXT` (a name was limited to 255 characters for all languages together; now 255 per language, addresses 2048). Unique key (`type`, `scope`) replaces (`type`, `root_location_id`).
- A menu with no root and no scope ("every site") is now served; before it was never found.

### Fixed
- An address that starts with `//` or `/\` (another host in disguise) is refused.

## [0.1.1] - 2026-12-08

### Fixed
- Works with the oldest versions that 0.1.0 allowed (CI now proves it). Requires `ibexa/content-forms` `^5.0.1` (it was only implied by `ibexa/admin-ui`), and the form of a draft no longer reads `ContentUpdateData::getVersionInfo()`, which `ibexa/content-forms` 5.0.1 does not have: there, the field type `menuitem` offered no menu to a content that was never published.
- The menus of the content of an item are read as an array whatever the version of Ibexa types the answer (`iterable` in the older ones).

## [0.1.0] - 2026-12-08

### Added
- First version of the package, which replaces `novactive/ezmenumanagerbundle` (see [UPGRADE.md](UPGRADE.md)). It keeps the tables `menu_manager_menu` and `menu_manager_menu_item` and the field type `menuitem`, so the menus and fields of an existing project carry over.
- An admin editor (Admin > Content > Menus) built on `masilia/ibexa-admin-kit`: a list with search, filters and bulk delete; the tree of the menu with drag and drop (and a row menu for the keyboard); a **content tree of the site** (the pages whose content type has a `menuitem` field, loaded one level at a time from the root of the menu's site) whose pages are dragged into the menu; a name and an address per language; the content browser of Ibexa to choose any other page; a notice (not an overwrite) when someone else saved the menu first. The trees use `@headless-tree/core` and `@headless-tree/react`, to install with `yarn add` (see the README).
- `MenuService` and `MenuResolver` contracts (`Masilia\Contracts\IbexaMenus`): the one way to read and write menus, for the admin, the console, the migrations and the assistant. A tree is saved whole, checked, in a transaction, against the version that was read.
- The field type `menuitem` in the content form: tick the menus of a page and drag the page to its place in the tree of each menu (a row menu moves it with the keyboard); kept in step on publish (main language), cleaned up on delete.
- Rendering through KnpMenu, cached with the tags of Ibexa (`cache_ttl`), built as the current user, and purged from the HTTP cache with `ibexa/http-cache`; the Twig function `masilia_menu(type, root?)`; the menus of the layout of `masilia/ibexa-blocks` when it is installed.
- The `menu` step for the Kaliop migrations (`create`, `load`, `update`, `delete`, with references), and the commands `masilia:menus:export`, `masilia:menus:import` (`--dry-run`, `--strict`) and `masilia:menus:check` (`--fix`).
- Six assistant capabilities with `masilia/ibexa-ai`: `menu.list`, `menu.tree`, `menu.add_items`, `menu.update_item`, `menu.move_item`, `menu.remove_items`.
- Policies `masilia_menu/view` and `masilia_menu/manage`; translations in English and French; a Symfony Flex recipe.
- Three idempotent migrations: they create the tables on a fresh install, add `content_id` and the indexes and unique keys (and stop, listing the rows, if the data would break them), and rename the policies.

### Changed
- **Breaking** (from the Novactive bundle): the configuration key `nova_menu_manager.*.menu_types` is `masilia_ibexa_menus.system.*.menu_types`; the policies `menu_manager/*` are `masilia_menu/*`; the admin pages are `/menus` and the front preview page is removed; the Twig functions `ezmenumanager_menu_jstree` and `ezmenumanager_breadcrumb`, the service `MenuBuilder` and the tag `ezmenumanager.menuitemtype` are removed. See [UPGRADE.md](UPGRADE.md).

### Fixed
- Compared with the Novactive bundle: a name or an address is no longer lost on a save (a value of `0` or an empty text was filtered out), the names per language no longer collapse after a move, two items that point at the same page are both kept, the menu cache is used and invalidated by what changes, a menu built for an editor is no longer served to visitors, a rename or move of a page changes the menu at once, and the bulk delete and the field type checkboxes work on Ibexa 5.

[Unreleased]: https://github.com/MasiliaLabs/ibexa-menus/compare/0.2.2...HEAD
[0.2.2]: https://github.com/MasiliaLabs/ibexa-menus/compare/0.2.1...0.2.2
[0.2.1]: https://github.com/MasiliaLabs/ibexa-menus/compare/0.2.0...0.2.1
[0.2.0]: https://github.com/MasiliaLabs/ibexa-menus/compare/0.1.1...0.2.0
[0.1.1]: https://github.com/MasiliaLabs/ibexa-menus/compare/0.1.0...0.1.1
[0.1.0]: https://github.com/MasiliaLabs/ibexa-menus/releases/tag/0.1.0
