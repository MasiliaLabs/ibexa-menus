// What the widget of the field "menuitem" decides, with no React: which menus the content is in, under which item, at which place, and the
// JSON that goes back to the input of the form. The server reads that JSON as the placements of the field (id, menuId, parentId, position,
// moved) and puts the menus in line when the content is published.

export type Kind = 'link' | 'container' | 'content';

/** An item of a menu, as the server offers it: a label to read, and what is under it. */
export interface NodeDto {
    id: number;
    label: string;
    kind: Kind;
    children: NodeDto[];
}

export interface MenuDto {
    id: number;
    name: string;
    items: NodeDto[];
    /** The items of the page this one is created under: where a child page is expected to go */
    defaultParents: number[];
    /** Whether the user may place pages in this menu: otherwise it is shown as it is and cannot be changed */
    editable: boolean;
    /** False for a menu that came without its items: they are fetched when the editor ticks it */
    loaded: boolean;
}

/** Where the content is in a menu. `id` is null for an item that does not exist yet; `moved` says that an existing item was moved on purpose. */
export interface Placement {
    id: number | null;
    menuId: number;
    parentId: number | null;
    position: number;
    moved: boolean;
}

export interface Options {
    /** Only the form in the main language of the content says where it is */
    editable: boolean;
    language: string;
    menus: MenuDto[];
    /** The name of the page being edited: what its node shows in the menu tree */
    label: string;
    /** The contents the page is (or will be) under: the server finds where a child page is expected with them */
    parentContentIds: number[];
    /** Where the content is in the menus now (the menus are the truth: the editor of the menus changes them without a new version) */
    current: Placement[];
}

const KINDS: readonly Kind[] = ['link', 'container', 'content'];

function isRecord(value: unknown): value is Record<string, unknown> {
    return value !== null && typeof value === 'object' && !Array.isArray(value);
}

function int(value: unknown): number | null {
    return typeof value === 'number' && Number.isInteger(value) ? value : null;
}

function nodes(value: unknown): NodeDto[] {
    if (!Array.isArray(value)) {
        return [];
    }

    return value.flatMap((entry: unknown): NodeDto[] => {
        if (!isRecord(entry)) {
            return [];
        }
        const id = int(entry.id);
        if (id === null) {
            return [];
        }
        const kind = KINDS.find((candidate) => candidate === entry.kind) ?? 'link';

        return [{ id, label: typeof entry.label === 'string' ? entry.label : `#${id}`, kind, children: nodes(entry.children) }];
    });
}

/** One menu as the server describes it (in the options of the page or in the answer of the route of a menu); null when it is not one. */
export function readMenu(entry: unknown): MenuDto | null {
    if (!isRecord(entry)) {
        return null;
    }
    const id = int(entry.id);
    if (id === null) {
        return null;
    }

    return {
        id,
        name: typeof entry.name === 'string' ? entry.name : `#${id}`,
        items: nodes(entry.items),
        defaultParents: (Array.isArray(entry.defaultParents) ? (entry.defaultParents as unknown[]) : []).flatMap((parent) => int(parent) ?? []),
        editable: entry.editable !== false,
        loaded: entry.loaded !== false,
    };
}

/** The address that gives the items of a menu: `menuUrl` is the one of the menu 0, as the page writes it. */
export function menuHref(menuUrl: string, menuId: number, language: string, parentContentIds: readonly number[]): string {
    const base = menuUrl.replace(/\/0(\/placement)$/, `/${menuId}$1`);
    const query = new URLSearchParams({ language });
    if (parentContentIds.length > 0) {
        query.set('parents', parentContentIds.join(','));
    }

    return `${base}?${query.toString()}`;
}

/** The options of the widget, from what the page hands over: anything that is not what it expects is left out. */
export function readOptions(raw: unknown): Options {
    const source = isRecord(raw) ? raw : {};
    const menus = (Array.isArray(source.menus) ? (source.menus as unknown[]) : []).flatMap((entry: unknown): MenuDto[] => {
        const menu = readMenu(entry);

        return menu === null ? [] : [menu];
    });
    const current = (Array.isArray(source.current) ? (source.current as unknown[]) : []).flatMap((entry: unknown): Placement[] => {
        if (!isRecord(entry)) {
            return [];
        }
        const menuId = int(entry.menuId);
        if (menuId === null) {
            return [];
        }

        return [{ id: int(entry.id), menuId, parentId: int(entry.parentId), position: int(entry.position) ?? 0, moved: false }];
    });

    return {
        editable: source.editable !== false,
        language: typeof source.language === 'string' ? source.language : '',
        menus,
        label: typeof source.label === 'string' ? source.label : '',
        parentContentIds: (Array.isArray(source.parentContentIds) ? (source.parentContentIds as unknown[]) : []).flatMap((id) => int(id) ?? []),
        current,
    };
}

/** What the widget starts from: the content where it is now, nothing moved. */
export function initialPlacements(options: Options): Placement[] {
    return options.current.filter((placement) => options.menus.some((menu) => menu.id === placement.menuId));
}

/** The placement that the widget edits for a menu (a content may be in a menu more than once: the first is the one shown). */
export function placementOf(placements: readonly Placement[], menuId: number): Placement | undefined {
    return placements.find((placement) => placement.menuId === menuId);
}

function find(items: readonly NodeDto[], id: number): NodeDto | undefined {
    for (const item of items) {
        if (item.id === id) {
            return item;
        }
        const inside = find(item.children, id);
        if (inside !== undefined) {
            return inside;
        }
    }

    return undefined;
}

function idsUnder(node: NodeDto): number[] {
    return node.children.flatMap((child) => [child.id, ...idsUnder(child)]);
}

/** The items under a parent (the first level for null), without the item of the content itself: the places it may take. */
function siblings(menu: MenuDto, parentId: number | null, ownId: number | null): NodeDto[] {
    const items = parentId === null ? menu.items : (find(menu.items, parentId)?.children ?? []);

    return items.filter((item) => item.id !== ownId);
}

function replace(placements: readonly Placement[], menuId: number, change: (placement: Placement) => Placement): Placement[] {
    let done = false;

    return placements.map((placement) => {
        if (done || placement.menuId !== menuId) {
            return placement;
        }
        done = true;

        return change(placement);
    });
}

/** Tick a menu: the content goes under the item of its parent page when the menu has it, else at the first level, at the end. */
export function toggleMenu(placements: readonly Placement[], menu: MenuDto, on: boolean): Placement[] {
    if (!on) {
        return placements.filter((placement) => placement.menuId !== menu.id);
    }
    if (placementOf(placements, menu.id) !== undefined) {
        return [...placements];
    }
    const parentId = menu.defaultParents[0] ?? null;

    return [...placements, { id: null, menuId: menu.id, parentId, position: siblings(menu, parentId, null).length, moved: false }];
}

/** The value of the input: the placements as the field stores them; nothing when there are none. */
export function serialize(placements: readonly Placement[]): string {
    if (placements.length === 0) {
        return '';
    }

    return JSON.stringify(
        placements.map((placement) => ({ id: placement.id, menuId: placement.menuId, parentId: placement.parentId, position: placement.position, moved: placement.moved })),
    );
}

/** The id of the top of the menu tree in the tree component. */
export const ROOT_KEY = '__menu__';

/** The key of the node of the page being edited in the menu tree (the other nodes are `item-<id>`). */
export const OWN_KEY = 'own';

/** A node of the menu tree of the field: an item of the menu, or the page itself (`own`), the only one that can be dragged. */
export interface GhostNode {
    key: string;
    label: string;
    kind: Kind;
    own: boolean;
    children: GhostNode[];
}

export function itemKey(id: number): string {
    return `item-${id}`;
}

/** The id of the item that a key of the menu tree stands for; null for the top of the tree, the page itself or what is not a key. */
export function idOfKey(key: string): number | null {
    const match = /^item-(\d+)$/.exec(key);

    return match === null ? null : Number.parseInt(match[1], 10);
}

function ghostChildren(items: readonly NodeDto[], ownId: number | null): GhostNode[] {
    return items
        .filter((item) => item.id !== ownId)
        .map((item) => ({ key: itemKey(item.id), label: item.label, kind: item.kind, own: false, children: ghostChildren(item.children, ownId) }));
}

/**
 * The tree of a menu as the field shows it: the items of the menu, and the page at the place the placement says (the item it already has,
 * with what is under it, or a new node). The page is under `parentId` at `position` among its siblings without itself.
 */
export function ghostTree(menu: MenuDto, placement: Placement, label: string): GhostNode[] {
    const own = placement.id === null ? undefined : find(menu.items, placement.id);
    const ghost: GhostNode = { key: OWN_KEY, label, kind: 'content', own: true, children: own === undefined ? [] : ghostChildren(own.children, placement.id) };
    const top = ghostChildren(menu.items, placement.id);

    const insert = (list: GhostNode[]): GhostNode[] => {
        const at = Math.max(0, Math.min(placement.position, list.length));

        return [...list.slice(0, at), ghost, ...list.slice(at)];
    };
    if (placement.parentId === null) {
        return insert(top);
    }
    const parentKey = itemKey(placement.parentId);
    const put = (list: GhostNode[]): { list: GhostNode[]; done: boolean } => {
        let done = false;
        const next = list.map((node) => {
            if (node.key === parentKey) {
                done = true;

                return { ...node, children: insert(node.children) };
            }
            const inside = put(node.children);
            done ||= inside.done;

            return inside.done ? { ...node, children: inside.list } : node;
        });

        return { list: next, done };
    };
    const placed = put(top);

    return placed.done ? placed.list : [...top, ghost];
}

/** Whether the page may be dropped under this key: the top of the tree, or an item of the menu that is not the page's own or under it. */
export function canDropGhost(menu: MenuDto, placement: Placement, parentKey: string): boolean {
    if (parentKey === ROOT_KEY) {
        return true;
    }
    const id = idOfKey(parentKey);
    if (id === null || find(menu.items, id) === undefined) {
        return false;
    }
    const own = placement.id === null ? undefined : find(menu.items, placement.id);

    return own === undefined || (own.id !== id && !idsUnder(own).includes(id));
}

/** The page of a menu moved to a place: under `parentId` at `position` among its siblings (null: the end). A place the page cannot take, or the one it has, changes nothing. */
export function moveTo(placements: readonly Placement[], menu: MenuDto, parentId: number | null, position: number | null): Placement[] {
    const placement = placementOf(placements, menu.id);
    if (placement === undefined || (parentId !== null && !canDropGhost(menu, placement, itemKey(parentId)))) {
        return [...placements];
    }
    const length = siblings(menu, parentId, placement.id).length;
    const at = position === null ? length : Math.max(0, Math.min(position, length));
    if (placement.parentId === parentId && placement.position === at) {
        return [...placements];
    }

    return replace(placements, menu.id, (current) => ({ ...current, parentId, position: at, moved: current.id !== null }));
}

/** What the tree component says of a drop of the page: the key of the item it lands under, and the index when it lands between two items. */
export function dropOnGhost(placements: readonly Placement[], menu: MenuDto, targetKey: string, insertionIndex?: number): Placement[] {
    const placement = placementOf(placements, menu.id);
    if (placement === undefined || !canDropGhost(menu, placement, targetKey)) {
        return [...placements];
    }

    return moveTo(placements, menu, targetKey === ROOT_KEY ? null : idOfKey(targetKey), insertionIndex ?? null);
}

export type Nudge = 'up' | 'down' | 'indent' | 'outdent';

function parentIdOf(items: readonly NodeDto[], id: number, parent: number | null = null): number | null | undefined {
    for (const item of items) {
        if (item.id === id) {
            return parent;
        }
        const inside = parentIdOf(item.children, id, item.id);
        if (inside !== undefined) {
            return inside;
        }
    }

    return undefined;
}

/** The keyboard way to place the page: one place up or down, under the item above it, or out of its parent (the same as the row menu of the editor). */
export function nudge(placements: readonly Placement[], menu: MenuDto, how: Nudge): Placement[] {
    const placement = placementOf(placements, menu.id);
    if (placement === undefined) {
        return [...placements];
    }
    const brothers = siblings(menu, placement.parentId, placement.id);
    switch (how) {
        case 'up':
            return placement.position > 0 ? moveTo(placements, menu, placement.parentId, placement.position - 1) : [...placements];
        case 'down':
            return placement.position < brothers.length ? moveTo(placements, menu, placement.parentId, placement.position + 1) : [...placements];
        case 'indent': {
            const above = brothers[placement.position - 1];

            return above === undefined ? [...placements] : moveTo(placements, menu, above.id, null);
        }
        case 'outdent': {
            if (placement.parentId === null) {
                return [...placements];
            }
            const grandParent = parentIdOf(menu.items, placement.parentId) ?? null;
            const among = siblings(menu, grandParent, placement.id);

            return moveTo(placements, menu, grandParent, among.findIndex((item) => item.id === placement.parentId) + 1);
        }
    }
}
