import React, { useMemo, useRef, useState } from 'react';
import { useTree } from '@headless-tree/react';

import { IconSvg, Muted, Spinner } from '@masilia-admin-kit';
import { notify } from '@masilia-admin-kit/lib';
import { Button, Tag } from '@masilia-admin-kit/ids';

import { ASYNC_FEATURES, RowControls, scrollToItem, TreeRowShell, TreeShell, TREE_INDENT } from '../tree/TreeShell';
import type { Api } from './api';
import { ContentSearch, ContentSearchField } from './ContentSearch';
import { alreadyIn, contentIdsOf, DRAG_FORMAT, dragPayload, isDraggable, mergeChildren, searchTerm } from './contentTree';
import type { ContentTreeNodeDto, ContentTreePageDto, DraggedPage } from './contentTree';
import { t } from './messages';
import type { MenuNode } from './types';

const ROOT = 'root';
/** How many children one window asks for (the server keeps it under 200). */
const WINDOW = 50;

const ROOT_ENTRY = { root: true } as const;
interface MoreEntry {
    more: true;
    parentId: string;
}
type Entry = ContentTreeNodeDto | typeof ROOT_ENTRY | MoreEntry;

// An item whose data is still being fetched has none yet (null): it is neither a page nor a "show more".
function isPage(entry: Entry | null | undefined): entry is ContentTreeNodeDto {
    return entry !== undefined && entry !== null && 'locationId' in entry;
}

function isMore(entry: Entry | null | undefined): entry is MoreEntry {
    return entry !== undefined && entry !== null && 'more' in entry;
}

const idOf = (node: ContentTreeNodeDto): string => `loc-${node.locationId}`;
const moreId = (parentId: string): string => `more-${parentId}`;

interface Window {
    children: ContentTreeNodeDto[];
    nextOffset: number;
    hasMore: boolean;
}

interface ContentTreeProps {
    api: Api;
    menuId: number;
    /** What the menu has now, saved or not: a page it has is marked */
    menuNodes: readonly MenuNode[];
    /** The menu is as it was saved (nothing changed in the editor yet) */
    saved: boolean;
    canManage: boolean;
    /** A page found by the search, added to the menu without a drag */
    onAddPage: (page: DraggedPage) => void;
}

/**
 * The content of the site of the menu, from its root, one location at a time (what is under a container is fetched when it is opened).
 * Only the pages that can go in a menu are dragged, into the menu tree; a container is there to walk down to them.
 */
export function ContentTree({ api, menuId, menuNodes, saved, canManage, onAddPage }: ContentTreeProps): React.ReactElement {
    const entries = useRef(new Map<string, Entry>([[ROOT, ROOT_ENTRY]]));
    const windows = useRef(new Map<string, Window>());
    const [rootLoaded, setRootLoaded] = useState(false);
    const [more, setMore] = useState<string | null>(null);
    const [text, setText] = useState('');
    const inMenu = useMemo(() => contentIdsOf(menuNodes), [menuNodes]);

    const idsOf = (parentId: string): string[] => {
        const window = windows.current.get(parentId);
        if (window === undefined) {
            return [];
        }

        return [...window.children.map(idOf), ...(window.hasMore ? [moreId(parentId)] : [])];
    };

    const fetchWindow = async (parentId: string, offset: number): Promise<void> => {
        const parent = entries.current.get(parentId);
        const locationId = parentId === ROOT ? null : isPage(parent) ? parent.locationId : null;
        const result = await api.contentTree(menuId, locationId, offset, WINDOW);
        if (!result.ok) {
            notify('error', t('content.load_failed'));
            windows.current.set(parentId, windows.current.get(parentId) ?? { children: [], nextOffset: offset, hasMore: false });

            return;
        }
        store(parentId, result.data);
    };

    const store = (parentId: string, page: ContentTreePageDto): void => {
        const previous = windows.current.get(parentId);
        const children = page.offset === 0 || previous === undefined ? page.children : mergeChildren(previous.children, page.children);
        for (const child of children) {
            entries.current.set(idOf(child), child);
        }
        entries.current.set(moreId(parentId), { more: true, parentId });
        windows.current.set(parentId, { children, nextOffset: page.nextOffset, hasMore: page.hasMore });
    };

    const tree = useTree<Entry>({
        rootItemId: ROOT,
        getItemName: (item) => {
            const entry = item.getItemData();

            return isPage(entry) ? entry.name : '';
        },
        isItemFolder: (item) => {
            const entry = item.getItemData();

            return entry === undefined || entry === ROOT_ENTRY || (isPage(entry) && entry.isContainer);
        },
        indent: TREE_INDENT,
        scrollToItem,
        canReorder: false,
        canDrop: () => false,
        // Nothing is dropped on this tree: a folder must not open because a page is dragged over it.
        openOnDropDelay: 0,
        canDrag: (items) => canManage && items.every((item) => {
            const entry = item.getItemData();

            return isPage(entry) && isDraggable(entry);
        }),
        createForeignDragObject: (items) => ({
            format: DRAG_FORMAT,
            data: dragPayload(items.flatMap((item) => {
                const entry = item.getItemData();

                return isPage(entry) ? [entry] : [];
            })),
            dropEffect: 'copy',
            effectAllowed: 'copy',
        }),
        dataLoader: {
            getItem: async (id) => entries.current.get(id) ?? ROOT_ENTRY,
            getChildren: async (id) => {
                if (!windows.current.has(id)) {
                    await fetchWindow(id, 0);
                    if (id === ROOT) {
                        setRootLoaded(true);
                    }
                }

                return idsOf(id);
            },
        },
        features: ASYNC_FEATURES,
    });

    const showMore = async (parentId: string): Promise<void> => {
        const window = windows.current.get(parentId);
        if (window === undefined || more !== null) {
            return;
        }
        setMore(parentId);
        await fetchWindow(parentId, window.nextOffset);
        await tree.getItemInstance(parentId).invalidateChildrenIds();
        setMore(null);
    };

    const items = tree.getItems();

    return (
        <div className="masilia-menus-content">
            <h2 className="masilia-menus-content__heading">{t('content.title')}</h2>
            <p className="masilia-menus-content__hint"><Muted>{t('content.hint')}</Muted></p>
            <div className="masilia-menus-content__search"><ContentSearchField value={text} onChange={setText} /></div>
            {searchTerm(text) !== null ? <ContentSearch api={api} menuId={menuId} text={text} inMenu={inMenu} saved={saved} canManage={canManage} onAdd={onAddPage} /> : null}
            <div hidden={searchTerm(text) !== null}>
                <TreeShell
                    tree={tree}
                    label={t('content.title')}
                    footer={!rootLoaded
                        ? <p role="status"><Muted><Spinner label={t('content.loading')} /> {t('content.loading')}</Muted></p>
                        : items.length === 0 ? <p><Muted>{t('content.empty')}</Muted></p> : null}
                >
                    {items.map((item) => {
                        const entry = item.getItemData();
                        if (isMore(entry)) {
                            return (
                                <TreeRowShell key={item.getId()} item={item} muted>
                                    <RowControls>
                                        <Button type="tertiary" size="small" disabled={more !== null} onClick={() => void showMore(entry.parentId)}>{t('content.load_more')}</Button>
                                    </RowControls>
                                </TreeRowShell>
                            );
                        }
                        if (!isPage(entry)) {
                            return null;
                        }
                        const draggable = canManage && isDraggable(entry);

                        return (
                            <TreeRowShell key={item.getId()} item={item} muted={!isDraggable(entry)}>
                                {draggable ? <span className="masilia-menus-item__handle" aria-label={t('content.drag', { name: entry.name })} role="img"><IconSvg name="drag" size="small" /></span> : <span className="masilia-menus-item__spacer" />}
                                {entry.isContainer ? <span className="masilia-menus-item__toggle" aria-hidden="true"><IconSvg name={item.isExpanded() ? 'arrow-down' : 'arrow-right'} size="tiny" /></span> : <span className="masilia-menus-item__spacer" />}
                                <span className="masilia-menus-item__main">
                                    <IconSvg name={entry.eligible || !entry.isContainer ? 'file-text' : 'folder'} size="small" />
                                    <span className="masilia-menus-item__name">{entry.name}</span>
                                    {item.isLoading() ? <Spinner label={t('content.loading')} /> : null}
                                </span>
                                <span className="masilia-menus-item__badges">
                                    {entry.hidden ? <Tag type="warning" size="small">{t('badge.hidden')}</Tag> : null}
                                    {isDraggable(entry) && alreadyIn(entry, inMenu, saved) ? <Tag type="info" size="small">{t('content.in_menu')}</Tag> : null}
                                </span>
                            </TreeRowShell>
                        );
                    })}
                </TreeShell>
            </div>
        </div>
    );
}
