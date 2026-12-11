import { request } from '@masilia-admin-kit/lib';
import type { ApiResult, Fetcher } from '@masilia-admin-kit/lib';
import type { ContentTreeNodeDto, ContentTreePageDto } from './contentTree';
import type { RevisionDto } from './history';
import { headerPayload } from './scopes';
import type { ListData, MenuDto, MenuHeader, Payload, SavedData, TreeData } from './types';

/** The calls of the menus page: one function for each thing it asks of the server. `base` is the address of the `list` route (the page knows its siteaccess prefix: the script does not guess it). */
export function createApi(fetcher: Fetcher, failed: string, base: string) {
    return {
        list: () => request<ListData>(fetcher, 'GET', base, undefined, failed),
        load: (id: number) => request<TreeData>(fetcher, 'GET', `${base}/${id}`, undefined, failed),
        create: (header: MenuHeader) => request<{ menu: MenuDto }>(fetcher, 'POST', base, headerPayload(header), failed),
        save: (id: number, payload: Payload) => request<SavedData>(fetcher, 'PUT', `${base}/${id}`, payload, failed),
        remove: (id: number) => request<null>(fetcher, 'DELETE', `${base}/${id}`, undefined, failed),
        /** Where the file of a menu is downloaded from. */
        exportUrl: (id: number) => exportHref(base, id),
        /** What was saved in a menu, newest first. */
        revisions: (id: number) => request<{ revisions: RevisionDto[] }>(fetcher, 'GET', `${base}/${id}/revisions`, undefined, failed),
        /** The items of an earlier revision put back, over the version that the editor read. */
        restore: (id: number, revision: number, version: string) => request<SavedData>(fetcher, 'POST', `${base}/${id}/revisions/${revision}/restore`, { version }, failed),
        /** The pages of the site of a menu whose name has the text in it. */
        searchContent: (menuId: number, text: string) => request<{ results: ContentTreeNodeDto[] }>(fetcher, 'GET', contentSearchHref(base, menuId, text), undefined, failed),
        /** One location of the content tree and a window on its children; no location: where the tree of the menu starts. */
        contentTree: (menuId: number, locationId: number | null, offset: number, limit: number) => request<ContentTreePageDto>(fetcher, 'GET', contentTreeHref(base, menuId, locationId, offset, limit), undefined, failed),
    };
}

export type Api = ReturnType<typeof createApi>;
export type { ApiResult };

/** The address of the editor of a menu, from the one the page gives for the menu 0. */
export function editHref(editUrl: string, id: number): string {
    return /\/0$/.test(editUrl) ? editUrl.replace(/\/0$/, `/${id}`) : `${editUrl.replace(/\/$/, '')}/${id}`;
}

/** A refusal of a save that says "the menu was changed since you read it" and not "this value is wrong": the server gives no problem with it. */
export function isVersionConflict(result: { ok: false; status: number; problems: readonly unknown[] }): boolean {
    return result.status === 409 && result.problems.length === 0;
}

/** The address of the file of a menu (`base` is the address of the list route). */
export function exportHref(base: string, id: number): string {
    return `${base}/${id}/export`;
}

/** The address of the search in the content of a menu (`base` is the address of the list route). */
export function contentSearchHref(base: string, menuId: number, text: string): string {
    return `${base}/content-tree/search?${new URLSearchParams({ menu_id: String(menuId), q: text }).toString()}`;
}

/** The address of a window on the content tree (`base` is the address of the list route). */
export function contentTreeHref(base: string, menuId: number, locationId: number | null, offset: number, limit: number): string {
    const query = new URLSearchParams({ menu_id: String(menuId), offset: String(offset), limit: String(limit) });
    if (locationId !== null) {
        query.set('location_id', String(locationId));
    }

    return `${base}/content-tree?${query.toString()}`;
}
