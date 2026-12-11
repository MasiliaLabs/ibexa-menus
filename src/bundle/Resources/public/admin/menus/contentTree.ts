import type { ContentRef, MenuNode } from './types';

/** A location of the content tree, as the server gives it (`GET /api/masilia/menus/content-tree`). */
export interface ContentTreeNodeDto {
    locationId: number;
    contentId: number;
    name: string;
    contentTypeIdentifier: string;
    isContainer: boolean;
    /** Its content type can be put in a menu (a container that is not is only there to walk down to the pages) */
    eligible: boolean;
    hidden: boolean;
    /** The menu already has an item for this page */
    inMenu: boolean;
}

export interface ContentTreePageDto {
    location: ContentTreeNodeDto;
    children: ContentTreeNodeDto[];
    total: number;
    offset: number;
    hasMore: boolean;
    /** Where the next window starts (the window is on the children Ibexa lists, not only on the ones shown) */
    nextOffset: number;
}

/** The least text that is searched for: one letter would find half of the site. */
export const MIN_SEARCH = 2;

/** The text to search for, or null when it is too short to search. */
export function searchTerm(text: string): string | null {
    const term = text.trim();

    return term.length >= MIN_SEARCH ? term : null;
}

/** What travels with a drag from the content tree to the menu tree. */
export interface DraggedPage {
    contentId: number;
    locationId: number;
    name: string;
    hidden: boolean;
}

/** The `format` of the drag object: only the menu tree takes it. */
export const DRAG_FORMAT = 'application/x-masilia-menu-page';

/** Only a page that can go in a menu is dragged. */
export function isDraggable(node: ContentTreeNodeDto): boolean {
    return node.eligible;
}

/** The drag object of some nodes (what is not draggable is left out), as a string. */
export function dragPayload(nodes: readonly ContentTreeNodeDto[]): string {
    const pages: DraggedPage[] = nodes
        .filter(isDraggable)
        .map((node) => ({ contentId: node.contentId, locationId: node.locationId, name: node.name, hidden: node.hidden }));

    return JSON.stringify(pages);
}

function isRecord(value: unknown): value is Record<string, unknown> {
    return value !== null && typeof value === 'object' && !Array.isArray(value);
}

/** The pages of a drag object. What comes from anywhere in the page can be dropped on the tree: whatever is not a page is left out. */
export function parseDragPayload(raw: string): DraggedPage[] {
    let value: unknown;
    try {
        value = JSON.parse(raw);
    } catch {
        return [];
    }
    if (!Array.isArray(value)) {
        return [];
    }

    return value.flatMap((entry: unknown): DraggedPage[] => {
        if (!isRecord(entry) || !Number.isInteger(entry.contentId) || !Number.isInteger(entry.locationId) || (entry.contentId as number) < 1) {
            return [];
        }

        return [
            {
                contentId: entry.contentId as number,
                locationId: entry.locationId as number,
                name: typeof entry.name === 'string' ? entry.name : '',
                hidden: entry.hidden === true,
            },
        ];
    });
}

/** The content an item of the menu points at, from a dragged page: the same shape as a page chosen with the content browser. */
export function pageContent(page: DraggedPage): ContentRef {
    return { id: page.contentId, name: page.name, locationId: page.locationId, available: true, hidden: page.hidden };
}

/** The pages the menu being edited has now (saved or not). */
export function contentIdsOf(nodes: readonly MenuNode[]): Set<number> {
    const ids = new Set<number>();
    const walk = (list: readonly MenuNode[]): void => {
        for (const node of list) {
            if (node.content !== null) {
                ids.add(node.content.id);
            }
            walk(node.children);
        }
    };
    walk(nodes);

    return ids;
}

/**
 * Whether the menu has the page. While the menu is as it was saved the server's answer counts; once the editor changed it, the tree in the
 * editor is the truth (a page taken out and not saved yet is not in the menu any more, one added is).
 */
export function alreadyIn(node: ContentTreeNodeDto, ids: ReadonlySet<number>, saved: boolean): boolean {
    return ids.has(node.contentId) || (saved && node.inMenu);
}

/** The next window of children after the ones already loaded (a location shows once even if a window overlaps). */
export function mergeChildren(loaded: readonly ContentTreeNodeDto[], next: readonly ContentTreeNodeDto[]): ContentTreeNodeDto[] {
    const seen = new Set(loaded.map((node) => node.locationId));

    return [...loaded, ...next.filter((node) => !seen.has(node.locationId))];
}
