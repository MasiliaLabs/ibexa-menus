/** The kinds of item, as the API names them. */
export type Kind = 'link' | 'container' | 'content';

/** A text by language code: `{ 'eng-GB': 'About' }`. */
export type Texts = Record<string, string>;

/** What the editor shows of the content of an item. */
export interface ContentRef {
    id: number;
    name: string | null;
    locationId: number | null;
    available: boolean;
    hidden: boolean;
}

/** An item as the API gives it. */
export interface ApiItem {
    id: number;
    remoteId: string;
    kind: Kind;
    name: Texts;
    url: Texts;
    target: string | null;
    active: boolean;
    content: ContentRef | null;
    children: ApiItem[];
}

export interface MenuDto {
    id: number;
    remoteId: string;
    name: string;
    type: string | null;
    /** What the menu is for: the name of a site (a siteaccess group) or of a siteaccess; null for every site (or, with a location, a menu of before the scopes) */
    scope: string | null;
    /** The site that a menu of before the scopes would be given: the only one that has its location (null when there is none or several) */
    suggestedScope: string | null;
    /** The location of the tree of the menu: follows from the scope */
    rootLocationId: number | null;
    /** The root told by name, for the picker (null when there is none or it cannot be read) */
    root: { id: number; name: string; path: string[] } | null;
    itemCount: number;
    /** Whether the user may change this menu (the right can be limited to some sites) */
    canManage: boolean;
}

export interface ScopeDto {
    /** null for every site */
    id: string | null;
    kind: 'all' | 'site' | 'siteaccess';
    /** For a siteaccess: its site */
    site: string | null;
    siteaccesses: string[];
    root: { id: number; name: string } | null;
    /** The languages a menu for it is written in (those of its siteaccesses that the repository has enabled) */
    languages: LanguageDto[];
    /** Whether the user may make a menu for it */
    canCreate: boolean;
}

export interface MenuTypeDto {
    id: string;
    label: string;
}

export interface LanguageDto {
    code: string;
    name: string;
}

export interface ListData {
    menus: MenuDto[];
    types: MenuTypeDto[];
    scopes: ScopeDto[];
    languages: LanguageDto[];
    /** What each front siteaccess reads a text in: its own language first, then its fallbacks */
    chains: Record<string, string[]>;
    canManage: boolean;
}

export interface TreeData {
    menu: MenuDto;
    version: string;
    items: ApiItem[];
    /** The languages of the menu: those of its scope, and the ones in which an item already has a text */
    languages: LanguageDto[];
}

export interface SavedData extends TreeData {
    /** The ids given to the new items, by the key the page gave them */
    idMap: Record<string, number>;
}

/** An item in the editor: what the API gives, with a key of the page (the id of a saved item, or `new-<n>`). */
export interface MenuNode {
    key: string;
    id: number | null;
    remoteId: string | null;
    kind: Kind;
    name: Texts;
    url: Texts;
    target: string | null;
    active: boolean;
    content: ContentRef | null;
    children: MenuNode[];
}

/** The menu itself, as the header of the editor changes it. */
export interface MenuHeader {
    name: string;
    type: string | null;
    /** What the menu is for (null: every site) */
    scope: string | null;
    /** Only for a menu of before the scopes that no site matches: the location that it keeps while its scope is null */
    rootLocationId: number | null;
}

/** An item of the payload of a save. */
export interface PayloadItem {
    kind: Kind;
    id?: number;
    key?: string;
    name: Texts;
    url: Texts;
    target: string | null;
    active: boolean;
    contentId?: number;
    children: PayloadItem[];
}

export interface Payload {
    version: string;
    menu?: Record<string, unknown>;
    items: PayloadItem[];
}
