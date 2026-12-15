import React, { useEffect, useMemo, useRef } from 'react';
import type { DragTarget } from '@headless-tree/core';
import { useTree } from '@headless-tree/react';

import { IconSvg, MoreMenu, Muted, PopupMenuItem } from '@masilia-admin-kit';
import { Tag } from '@masilia-admin-kit/ids';

import { dropTargetOf, RowControls, scrollToItem, SYNC_FEATURES, TREE_INDENT, TreeRowShell, TreeShell } from '../tree/TreeShell';
import { DRAG_FORMAT, parseDragPayload } from './contentTree';
import type { DraggedPage } from './contentTree';
import { t } from './messages';
import { canDropMove, canDropNew, displayName, dropPlace, find, ROOT_KEY } from './tree';
import type { DropPlace } from './tree';
import type { Kind, MenuNode } from './types';

const ICONS: Record<Kind, string> = { link: 'link', container: 'folder', content: 'file-text' };

export type RowAction = 'up' | 'down' | 'indent' | 'outdent' | 'add_child' | 'delete';

/** The top of the tree is an entry too (the library wants a root); it is never drawn. */
const ROOT_ENTRY = { root: true } as const;
type Entry = MenuNode | typeof ROOT_ENTRY;

function isNode(entry: Entry | null | undefined): entry is MenuNode {
    return entry !== undefined && entry !== null && 'key' in entry;
}

interface Index {
    entries: Map<string, Entry>;
    children: Map<string, string[]>;
}

function indexOf(nodes: readonly MenuNode[]): Index {
    const entries = new Map<string, Entry>([[ROOT_KEY, ROOT_ENTRY]]);
    const children = new Map<string, string[]>([[ROOT_KEY, nodes.map((node) => node.key)]]);
    const walk = (list: readonly MenuNode[]): void => {
        for (const node of list) {
            entries.set(node.key, node);
            children.set(node.key, node.children.map((child) => child.key));
            walk(node.children);
        }
    };
    walk(nodes);

    return { entries, children };
}

interface MenuTreeProps {
    nodes: readonly MenuNode[];
    /** The keys of the items that are open */
    expanded: string[];
    onExpandedChange: (keys: string[]) => void;
    selectedKey: string | null;
    language: string;
    /** The keys of the items that cannot be saved as they are (shown once the person tried) */
    problems: ReadonlySet<string>;
    /** The siteaccesses that would not show an item, by its key (it has no name in their language) */
    untranslated: ReadonlyMap<string, readonly string[]>;
    canManage: boolean;
    onSelect: (key: string) => void;
    /** An item of the tree dropped at a place */
    onMove: (key: string, place: DropPlace) => void;
    /** Pages dragged from the content tree and dropped at a place */
    onAddPages: (pages: DraggedPage[], place: DropPlace) => void;
    onAction: (key: string, action: RowAction) => void;
}

function targetPlace(target: DragTarget<Entry>): DropPlace {
    const { itemId, insertionIndex } = dropTargetOf(target);

    return dropPlace(itemId, insertionIndex);
}

/**
 * The items of the menu as a tree. An item is dragged by its row: between two items to change its place, on a group to go in it, and to
 * the right or the left under the last item of a group to choose its level. Pages dragged from the content tree are dropped the same way.
 * The same moves are in the menu of each row, for the keyboard.
 */
export function MenuTree({ nodes, expanded, onExpandedChange, selectedKey, language, problems, untranslated, canManage, onSelect, onMove, onAddPages, onAction }: MenuTreeProps): React.ReactElement {
    const index = useMemo(() => indexOf(nodes), [nodes]);
    const current = useRef(index);
    current.current = index;

    const tree = useTree<Entry>({
        rootItemId: ROOT_KEY,
        getItemName: (item) => {
            const entry = item.getItemData();

            return isNode(entry) ? displayName(entry, language) || t('tree.untitled') : '';
        },
        isItemFolder: (item) => {
            const entry = item.getItemData();

            return !isNode(entry) || entry.kind === 'container' || entry.children.length > 0;
        },
        indent: TREE_INDENT,
        scrollToItem,
        canReorder: true,
        reorderAreaPercentage: 0.4,
        canDrag: () => canManage,
        canDrop: (items, target) => items.length === 1 && canDropMove(nodes, items[0].getId(), targetPlace(target)),
        onDrop: (items, target) => {
            const key = items[0]?.getId();
            if (key !== undefined) {
                onMove(key, targetPlace(target));
            }
        },
        canDragForeignDragObjectOver: (dataTransfer) => canManage && Array.from(dataTransfer.types).includes(DRAG_FORMAT),
        canDropForeignDragObject: (dataTransfer, target) => canManage && Array.from(dataTransfer.types).includes(DRAG_FORMAT) && canDropNew(nodes, targetPlace(target)),
        onDropForeignDragObject: (dataTransfer, target) => {
            const pages = parseDragPayload(dataTransfer.getData(DRAG_FORMAT));
            if (pages.length > 0) {
                onAddPages(pages, targetPlace(target));
            }
        },
        onPrimaryAction: (item) => onSelect(item.getId()),
        dataLoader: {
            getItem: (id) => current.current.entries.get(id) ?? ROOT_ENTRY,
            getChildren: (id) => current.current.children.get(id) ?? [],
        },
        state: { expandedItems: expanded },
        setExpandedItems: (updater) => onExpandedChange(typeof updater === 'function' ? updater(expanded) : updater),
        features: SYNC_FEATURES,
    });

    // The tree component keeps its own copy of the structure: it is told when the items changed.
    useEffect(() => {
        tree.rebuildTree();
    }, [index, tree]);

    return (
        <TreeShell
            tree={tree}
            label={t('tree.label')}
            footer={nodes.length === 0 ? <p className="masilia-menus-tree__empty"><Muted>{t('editor.empty')}</Muted> <Muted>{t('content.hint')}</Muted></p> : null}
        >
            {tree.getItems().map((item) => {
                const node = item.getItemData();
                if (!isNode(node)) {
                    return null;
                }
                const place = find(nodes, node.key);
                const label = displayName(node, language) || t('tree.untitled');
                const hasChildren = node.children.length > 0;

                return (
                    <TreeRowShell key={item.getId()} item={item} selected={node.key === selectedKey} toggleOnClick={false}>
                        {canManage ? <span className="masilia-menus-item__handle" aria-hidden="true"><IconSvg name="drag" size="small" /></span> : null}
                        {hasChildren ? (
                            <RowControls>
                                <button
                                    type="button"
                                    className="masilia-menus-item__toggle"
                                    aria-label={item.isExpanded() ? t('tree.collapse', { name: label }) : t('tree.expand', { name: label })}
                                    onClick={() => (item.isExpanded() ? item.collapse() : item.expand())}
                                >
                                    <IconSvg name={item.isExpanded() ? 'arrow-down' : 'arrow-right'} size="tiny" />
                                </button>
                            </RowControls>
                        ) : <span className="masilia-menus-item__spacer" />}
                        <span className="masilia-menus-item__main">
                            <IconSvg name={ICONS[node.kind]} size="small" />
                            <span className="masilia-menus-item__name">{label}</span>
                            <span className="masilia-menus-item__kind">{t(`kind.${node.kind}`)}</span>
                        </span>
                        <span className="masilia-menus-item__badges">
                            {!node.active ? <Tag type="neutral" size="small">{t('badge.inactive')}</Tag> : null}
                            {node.content !== null && !node.content.available ? <Tag type="error" size="small">{t('badge.unavailable')}</Tag> : null}
                            {node.content !== null && node.content.available && node.content.hidden ? <Tag type="warning" size="small">{t('badge.hidden')}</Tag> : null}
                            {problems.has(node.key) ? <Tag type="error" size="small">{t('badge.problem')}</Tag> : null}
                            {untranslated.has(node.key) ? <span title={t('badge.untranslated.title', { siteaccesses: (untranslated.get(node.key) ?? []).join(', ') })}><Tag type="warning" size="small">{t('badge.untranslated')}</Tag></span> : null}
                        </span>
                        {canManage ? (
                            <RowControls>
                                <MoreMenu label={t('row.menu', { name: label })}>
                                    <PopupMenuItem icon="arrow-up" disabled={place === null || place.index === 0} onClick={() => onAction(node.key, 'up')}>{t('row.up')}</PopupMenuItem>
                                    <PopupMenuItem icon="arrow-down" disabled={place === null || place.index === place.siblings.length - 1} onClick={() => onAction(node.key, 'down')}>{t('row.down')}</PopupMenuItem>
                                    <PopupMenuItem icon="arrow-right" disabled={place === null || place.index === 0} onClick={() => onAction(node.key, 'indent')}>{t('row.indent')}</PopupMenuItem>
                                    <PopupMenuItem icon="arrow-left" disabled={place === null || place.parentKey === null} onClick={() => onAction(node.key, 'outdent')}>{t('row.outdent')}</PopupMenuItem>
                                    <PopupMenuItem icon="link" onClick={() => onAction(node.key, 'add_child')}>{t('row.add_child')}</PopupMenuItem>
                                    <PopupMenuItem icon="trash" onClick={() => onAction(node.key, 'delete')}>{t('row.delete')}</PopupMenuItem>
                                </MoreMenu>
                            </RowControls>
                        ) : null}
                    </TreeRowShell>
                );
            })}
        </TreeShell>
    );
}
