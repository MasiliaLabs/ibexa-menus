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
    rootLocationId: number | null;
    /** The root told by name, for the picker (null when there is none or it cannot be read) */
    root: { id: number; name: string; path: string[] } | null;
    itemCount: number;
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
    languages: LanguageDto[];
    canManage: boolean;
}

export interface TreeData {
    menu: MenuDto;
    version: string;
    items: ApiItem[];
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
    menu?: MenuHeader;
    items: PayloadItem[];
}
