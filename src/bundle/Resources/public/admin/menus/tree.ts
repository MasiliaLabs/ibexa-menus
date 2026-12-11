import { pageContent } from './contentTree';
import type { DraggedPage } from './contentTree';
import { headerPayload } from './scopes';
import type { ApiItem, Kind, MenuHeader, MenuNode, Payload, PayloadItem, Texts } from './types';

/** The key of a saved item. */
export function keyOf(id: number): string {
    return `item-${id}`;
}

/** The tree of the API as the nodes of the editor. */
export function fromApi(items: readonly ApiItem[]): MenuNode[] {
    return items.map((item) => ({
        key: keyOf(item.id),
        id: item.id,
        remoteId: item.remoteId,
        kind: item.kind,
        name: { ...item.name },
        url: { ...item.url },
        target: item.target,
        active: item.active,
        content: item.content,
        children: fromApi(item.children),
    }));
}

/** A new item, not saved yet: the page gives it its key. */
export function createNode(kind: Kind, key: string, init: Partial<Omit<MenuNode, 'key' | 'kind' | 'children'>> = {}): MenuNode {
    return { id: null, remoteId: null, name: {}, url: {}, target: null, active: true, content: null, ...init, key, kind, children: [] };
}

export interface Place {
    node: MenuNode;
    /** The key of its parent, null at the first level */
    parentKey: string | null;
    index: number;
    siblings: readonly MenuNode[];
}

export function find(nodes: readonly MenuNode[], key: string, parentKey: string | null = null): Place | null {
    for (const [index, node] of nodes.entries()) {
        if (node.key === key) {
            return { node, parentKey, index, siblings: nodes };
        }
        const inside = find(node.children, key, node.key);
        if (inside !== null) {
            return inside;
        }
    }

    return null;
}

/** Whether a node is the one with this key or has it below. */
export function contains(node: MenuNode, key: string): boolean {
    return node.key === key || node.children.some((child) => contains(child, key));
}

/** How many items are below a node, at any depth. */
/** The items whose page is gone or hidden (in the order of the menu): what the visitor will not find where the item points. */
export function brokenItems(nodes: readonly MenuNode[]): MenuNode[] {
    return nodes.flatMap((node) => [
        ...(node.content !== null && (!node.content.available || node.content.hidden) ? [node] : []),
        ...brokenItems(node.children),
    ]);
}

/** The keys of the items above an item, from the first level down (what has to be open for the item to show). */
export function ancestorKeys(nodes: readonly MenuNode[], key: string): string[] {
    const place = find(nodes, key);
    if (place === null || place.parentKey === null) {
        return [];
    }

    return [...ancestorKeys(nodes, place.parentKey), place.parentKey];
}

export function descendantCount(node: MenuNode): number {
    return node.children.reduce((total, child) => total + 1 + descendantCount(child), 0);
}

export function count(nodes: readonly MenuNode[]): number {
    return nodes.reduce((total, node) => total + 1 + descendantCount(node), 0);
}

/** Whether `key` may go under `parentKey` (null: the first level): not into itself, not into what is below it. */
export function canDrop(nodes: readonly MenuNode[], key: string, parentKey: string | null): boolean {
    const place = find(nodes, key);
    if (place === null) {
        return false;
    }
    if (parentKey === null) {
        return true;
    }

    return find(nodes, parentKey) !== null && !contains(place.node, parentKey);
}

function without(nodes: readonly MenuNode[], key: string): MenuNode[] {
    return nodes.filter((node) => node.key !== key).map((node) => ({ ...node, children: without(node.children, key) }));
}

function insertAt(nodes: readonly MenuNode[], parentKey: string | null, node: MenuNode, index: number): MenuNode[] {
    if (parentKey === null) {
        const at = Math.max(0, Math.min(index, nodes.length));

        return [...nodes.slice(0, at), node, ...nodes.slice(at)];
    }

    return nodes.map((current) => (current.key === parentKey ? { ...current, children: insertAt(current.children, null, node, index) } : { ...current, children: insertAt(current.children, parentKey, node, index) }));
}

/**
 * Moves an item under a parent (null: the first level) at a place among the children it has once the item has left its old place. An
 * impossible move gives back the same tree.
 */
export function moveNode(nodes: readonly MenuNode[], key: string, parentKey: string | null, index: number): readonly MenuNode[] {
    const place = find(nodes, key);
    if (place === null || !canDrop(nodes, key, parentKey)) {
        return nodes;
    }

    return insertAt(without(nodes, key), parentKey, place.node, index);
}

/** A new item under a parent, at a place (the end by default). */
export function addNode(nodes: readonly MenuNode[], node: MenuNode, parentKey: string | null, index?: number): MenuNode[] {
    const target = parentKey === null ? nodes : (find(nodes, parentKey)?.node.children ?? nodes);

    return insertAt(nodes, parentKey !== null && find(nodes, parentKey) === null ? null : parentKey, node, index ?? target.length);
}

/** An item and what is below it. */
export function removeNode(nodes: readonly MenuNode[], key: string): MenuNode[] {
    return without(nodes, key);
}

/** An item changed wherever it is; what is not on the way to it is the same object, so a row that did not change is not drawn again. */
export function updateNode(nodes: readonly MenuNode[], key: string, patch: Partial<Omit<MenuNode, 'key' | 'children'>>): MenuNode[] {
    return nodes.map((node) => {
        if (node.key === key) {
            return { ...node, ...patch };
        }
        const children = updateNode(node.children, key, patch);

        return children.every((child, index) => child === node.children[index]) ? node : { ...node, children };
    });
}

/** One place up (-1) or down (+1) among its brothers. */
export function moveBy(nodes: readonly MenuNode[], key: string, delta: -1 | 1): readonly MenuNode[] {
    const place = find(nodes, key);
    if (place === null) {
        return nodes;
    }
    const target = place.index + delta;
    if (target < 0 || target >= place.siblings.length) {
        return nodes;
    }

    return moveNode(nodes, key, place.parentKey, target);
}

/** Becomes the last child of the brother above it. */
export function indent(nodes: readonly MenuNode[], key: string): readonly MenuNode[] {
    const place = find(nodes, key);
    if (place === null || place.index === 0) {
        return nodes;
    }
    const above = place.siblings[place.index - 1];

    return moveNode(nodes, key, above.key, above.children.length);
}

/** Becomes the brother that follows its parent. */
export function outdent(nodes: readonly MenuNode[], key: string): readonly MenuNode[] {
    const place = find(nodes, key);
    if (place === null || place.parentKey === null) {
        return nodes;
    }
    const parent = find(nodes, place.parentKey);
    if (parent === null) {
        return nodes;
    }

    return moveNode(nodes, key, parent.parentKey, parent.index + 1);
}

/** The same rule as the server's (`UrlPolicy`): a path, an anchor, or http, https, mailto and tel; nothing that hides a scheme. */
export function isAllowedUrl(url: string): boolean {
    const trimmed = url.trim();
    if (trimmed === '') {
        return true;
    }
    if (/[\u0000-\u001F\u007F\s]/.test(trimmed)) {
        return false;
    }
    if (trimmed.startsWith('/')) {
        // A path, not an address on another host: `//host` and `/\host` are one for a browser.
        return !/^\/[\\/]/.test(trimmed);
    }
    if (trimmed.startsWith('#')) {
        return true;
    }
    const scheme = /^([a-z][a-z0-9+.-]*):/i.exec(trimmed);

    return scheme !== null && ['http', 'https', 'mailto', 'tel'].includes(scheme[1].toLowerCase());
}

export interface Issue {
    key: string;
    field: 'name' | 'url' | 'content';
    /** The language of a url that is refused */
    language?: string;
}

const hasText = (texts: Texts): boolean => Object.values(texts).some((text) => text.trim() !== '');

/** What the server would refuse, found before the save: the item and the field, for the editor to show. */
export function validate(nodes: readonly MenuNode[]): Issue[] {
    return nodes.flatMap((node) => {
        const issues: Issue[] = [];
        if (node.kind !== 'content' && !hasText(node.name)) {
            issues.push({ key: node.key, field: 'name' });
        }
        if (node.kind === 'link') {
            for (const [language, text] of Object.entries(node.url)) {
                if (!isAllowedUrl(text)) {
                    issues.push({ key: node.key, field: 'url', language });
                }
            }
        }
        if (node.kind === 'content' && node.content === null) {
            issues.push({ key: node.key, field: 'content' });
        }

        return [...issues, ...validate(node.children)];
    });
}

/** The items of a save: the order is the position, a new item has its key (the answer maps it to its id). */
export function toPayloadItems(nodes: readonly MenuNode[]): PayloadItem[] {
    return nodes.map((node): PayloadItem => {
        const item: PayloadItem = {
            kind: node.kind,
            name: node.name,
            url: node.kind === 'link' ? node.url : {},
            target: node.target,
            active: node.active,
            children: toPayloadItems(node.children),
        };
        if (node.id !== null) {
            item.id = node.id;
        } else {
            item.key = node.key;
        }
        if (node.kind === 'content' && node.content !== null) {
            item.contentId = node.content.id;
        }

        return item;
    });
}

export function toPayload(nodes: readonly MenuNode[], version: string, header?: MenuHeader): Payload {
    return { version, ...(header === undefined ? {} : { menu: headerPayload(header) }), items: toPayloadItems(nodes) };
}

/** What changes when a tree is saved, as text: two trees with the same signature need no save. */
export function signature(nodes: readonly MenuNode[], header?: MenuHeader): string {
    return JSON.stringify([header ?? null, toPayloadItems(nodes)]);
}

/** The key a new item has once saved. */
export function keyAfterSave(key: string | null, idMap: Readonly<Record<string, number>>): string | null {
    if (key === null) {
        return null;
    }

    return key in idMap ? keyOf(idMap[key]) : key;
}

/** The text of an item in a language: the one it has there, else any it has, else what its content is called. */
export function displayName(node: MenuNode, language: string): string {
    const own = node.name[language]?.trim();
    if (own !== undefined && own !== '') {
        return own;
    }
    const other = Object.values(node.name).find((text) => text.trim() !== '');

    return other?.trim() ?? node.content?.name ?? '';
}

/** The item at the path of a problem of the server ("items.0.children.1.name"), and the field it is about. */
export function nodeAtPath(nodes: readonly MenuNode[], path: string): { node: MenuNode; field: string } | null {
    const parts = path.split('.');
    if (parts.shift() !== 'items') {
        return null;
    }
    let level: readonly MenuNode[] = nodes;
    let found: MenuNode | null = null;
    while (parts.length > 0 && /^\d+$/.test(parts[0])) {
        const node: MenuNode | undefined = level[Number(parts.shift())];
        if (node === undefined) {
            return null;
        }
        found = node;
        level = node.children;
        if (parts[0] === 'children') {
            parts.shift();
        }
    }

    return found === null ? null : { node: found, field: parts.join('.') };
}

/** The id of the top of the tree in the tree component (the items have their own keys). */
export const ROOT_KEY = '__menu__';

/** Where a drop lands: under a parent (null: the first level), at an index among the children it has once the dragged item has left (null: the end). */
export interface DropPlace {
    parentKey: string | null;
    index: number | null;
}

/**
 * The place of a drop, from what the tree component says: the item under which it lands and, when it lands between two items, the index
 * (a drop on an item is a drop at the end of its children). The index of the component counts after the dragged item has left its old
 * place, as `moveNode` does.
 */
export function dropPlace(targetKey: string, insertionIndex?: number): DropPlace {
    return { parentKey: targetKey === ROOT_KEY ? null : targetKey, index: insertionIndex === undefined ? null : Math.max(0, insertionIndex) };
}

/** Whether something new may be dropped there: under an item of the tree, or at the first level. */
export function canDropNew(nodes: readonly MenuNode[], place: DropPlace): boolean {
    return place.parentKey === null || find(nodes, place.parentKey) !== null;
}

/** Whether an item of the tree may be dropped there: not into itself, not into what is below it. */
export function canDropMove(nodes: readonly MenuNode[], key: string, place: DropPlace): boolean {
    return canDrop(nodes, key, place.parentKey);
}

/** An item of the tree moved to the place of a drop. An impossible drop gives back the same tree. */
export function dropMove(nodes: readonly MenuNode[], key: string, place: DropPlace): readonly MenuNode[] {
    return moveNode(nodes, key, place.parentKey, place.index ?? Number.POSITIVE_INFINITY);
}

/**
 * Pages dragged from the content tree, as new items of the kind "content", in the order they were dragged, from the place of the drop.
 * The keys come from `newKey`. A page that the menu already has is added again (it is allowed: the menu shows it twice).
 */
export function dropPages(nodes: readonly MenuNode[], pages: readonly DraggedPage[], place: DropPlace, newKey: () => string): { nodes: MenuNode[]; added: string[] } {
    if (!canDropNew(nodes, place)) {
        return { nodes: [...nodes], added: [] };
    }

    let result: MenuNode[] = [...nodes];
    const added: string[] = [];
    for (const [offset, page] of pages.entries()) {
        const key = newKey();
        result = addNode(result, createNode('content', key, { content: pageContent(page) }), place.parentKey, place.index === null ? undefined : place.index + offset);
        added.push(key);
    }

    return { nodes: result, added };
}
