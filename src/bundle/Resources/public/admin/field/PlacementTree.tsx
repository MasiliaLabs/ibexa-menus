import React, { useEffect, useMemo, useRef, useState } from 'react';
import { useTree } from '@headless-tree/react';

import { IconSvg, MoreMenu, PopupMenuItem } from '@masilia-admin-kit';
import { Tag } from '@masilia-admin-kit/ids';

import { dropTargetOf, RowControls, scrollToItem, SYNC_FEATURES, TREE_INDENT, TreeRowShell, TreeShell } from '../tree/TreeShell';
import { t } from '../menus/messages';
import { canDropGhost, dropOnGhost, ghostTree, itemKey, nudge, OWN_KEY, placementOf, ROOT_KEY, serialize } from './placement';
import type { GhostNode, MenuDto, Nudge, Placement } from './placement';

const ICONS: Record<GhostNode['kind'], string> = { link: 'link', container: 'folder', content: 'file-text' };

/** The top of the tree is an entry too (the library wants a root); it is never drawn. */
const ROOT_ENTRY = { root: true } as const;
type Entry = GhostNode | typeof ROOT_ENTRY;

function isNode(entry: Entry | null | undefined): entry is GhostNode {
    return entry !== undefined && entry !== null && 'key' in entry;
}

function indexOf(nodes: readonly GhostNode[]): { entries: Map<string, Entry>; children: Map<string, string[]> } {
    const entries = new Map<string, Entry>([[ROOT_KEY, ROOT_ENTRY]]);
    const children = new Map<string, string[]>([[ROOT_KEY, nodes.map((node) => node.key)]]);
    const walk = (list: readonly GhostNode[]): void => {
        for (const node of list) {
            entries.set(node.key, node);
            children.set(node.key, node.children.map((child) => child.key));
            walk(node.children);
        }
    };
    walk(nodes);

    return { entries, children };
}

function withChildren(nodes: readonly GhostNode[]): string[] {
    return nodes.flatMap((node) => (node.children.length > 0 ? [node.key, ...withChildren(node.children)] : []));
}

interface PlacementTreeProps {
    menu: MenuDto;
    placements: readonly Placement[];
    /** The name of the page: what its node shows (the page being created has none yet) */
    label: string;
    editable: boolean;
    onChange: (next: Placement[]) => void;
}

const NUDGES: ReadonlyArray<{ how: Nudge; icon: string; text: string }> = [
    { how: 'up', icon: 'arrow-up', text: 'row.up' },
    { how: 'down', icon: 'arrow-down', text: 'row.down' },
    { how: 'indent', icon: 'arrow-right', text: 'row.indent' },
    { how: 'outdent', icon: 'arrow-left', text: 'row.outdent' },
];

/**
 * A menu as a tree, with the page at the place it has in it: the one node that is dragged, to the place where it should go. The row menu of
 * the page does the same moves for the keyboard. What the editor does goes back as the placements of the field.
 */
export function PlacementTree({ menu, placements, label, editable, onChange }: PlacementTreeProps): React.ReactElement | null {
    const placement = placementOf(placements, menu.id);
    const name = label === '' ? t('field.this_page') : label;
    const nodes = useMemo(() => (placement === undefined ? [] : ghostTree(menu, placement, name)), [menu, placement, name]);
    const index = useMemo(() => indexOf(nodes), [nodes]);
    const current = useRef(index);
    current.current = index;
    const [expanded, setExpanded] = useState<string[]>(() => withChildren(nodes));
    const scroller = useRef<HTMLDivElement>(null);

    const tree = useTree<Entry>({
        rootItemId: ROOT_KEY,
        getItemName: (item) => {
            const entry = item.getItemData();

            return isNode(entry) ? entry.label : '';
        },
        // Any item can be a parent (a page may have pages under it in a menu), the page itself only when it has some.
        isItemFolder: (item) => {
            const entry = item.getItemData();

            return !isNode(entry) || !entry.own || entry.children.length > 0;
        },
        indent: TREE_INDENT,
        scrollToItem,
        canReorder: true,
        reorderAreaPercentage: 0.4,
        canDrag: (items) => editable && items.length === 1 && items[0].getId() === OWN_KEY,
        canDrop: (items, target) => placement !== undefined && items[0]?.getId() === OWN_KEY && canDropGhost(menu, placement, dropTargetOf(target).itemId),
        onDrop: (items, target) => {
            const { itemId, insertionIndex } = dropTargetOf(target);
            if (items[0]?.getId() === OWN_KEY) {
                onChange(dropOnGhost(placements, menu, itemId, insertionIndex));
            }
        },
        dataLoader: {
            getItem: (id) => current.current.entries.get(id) ?? ROOT_ENTRY,
            getChildren: (id) => current.current.children.get(id) ?? [],
        },
        state: { expandedItems: expanded },
        setExpandedItems: (updater) => setExpanded(typeof updater === 'function' ? updater(expanded) : updater),
        features: SYNC_FEATURES,
    });

    useEffect(() => {
        tree.rebuildTree();
    }, [index, tree]);

    // Where the page sits is always visible: its parent is opened when the page goes into it.
    const parentKey = placement === undefined || placement.parentId === null ? null : itemKey(placement.parentId);
    useEffect(() => {
        if (parentKey !== null) {
            setExpanded((keys) => (keys.includes(parentKey) ? keys : [...keys, parentKey]));
        }
    }, [parentKey]);

    // The list may be long: it opens with the page in view (inside the list: the page itself does not scroll). The rows exist after the
    // tree has been built, so this waits for them and runs once.
    const shown = useRef(false);
    useEffect(() => {
        const box = scroller.current;
        const own = box?.querySelector<HTMLElement>('[data-own="1"]');
        if (shown.current || box === null || box === undefined || own === null || own === undefined) {
            return;
        }
        shown.current = true;
        box.scrollTop = Math.max(0, own.offsetTop - box.clientHeight / 2);
    });

    if (placement === undefined) {
        return null;
    }

    const stuck = (how: Nudge): boolean => serialize(nudge(placements, menu, how)) === serialize(placements);

    return (
        <div ref={scroller} className="masilia-menu-placement__tree">
            <TreeShell tree={tree} label={menu.name}>
                {tree.getItems().map((item) => {
                    const node = item.getItemData();
                    if (!isNode(node)) {
                        return null;
                    }
                    const hasChildren = node.children.length > 0;

                    return (
                        <div key={item.getId()} data-own={node.own ? '1' : undefined}>
                            <TreeRowShell item={item} selected={node.own} toggleOnClick={false}>
                                {node.own && editable ? <span className="masilia-menus-item__handle" aria-hidden="true"><IconSvg name="drag" size="small" /></span> : <span className="masilia-menus-item__spacer" />}
                                {hasChildren ? (
                                    <RowControls>
                                        <button
                                            type="button"
                                            className="masilia-menus-item__toggle"
                                            aria-label={item.isExpanded() ? t('tree.collapse', { name: node.label }) : t('tree.expand', { name: node.label })}
                                            onClick={() => (item.isExpanded() ? item.collapse() : item.expand())}
                                        >
                                            <IconSvg name={item.isExpanded() ? 'arrow-down' : 'arrow-right'} size="tiny" />
                                        </button>
                                    </RowControls>
                                ) : <span className="masilia-menus-item__spacer" />}
                                <span className="masilia-menus-item__main">
                                    <IconSvg name={ICONS[node.kind]} size="small" />
                                    <span className="masilia-menus-item__name">{node.label}</span>
                                </span>
                                {node.own ? <span className="masilia-menus-item__badges"><Tag type="primary" size="small">{t('field.this_page')}</Tag></span> : null}
                                {node.own && editable ? (
                                    <RowControls>
                                        <MoreMenu label={t('row.menu', { name: node.label })}>
                                            {NUDGES.map(({ how, icon, text }) => (
                                                <PopupMenuItem key={how} icon={icon} disabled={stuck(how)} onClick={() => onChange(nudge(placements, menu, how))}>{t(text)}</PopupMenuItem>
                                            ))}
                                        </MoreMenu>
                                    </RowControls>
                                ) : null}
                            </TreeRowShell>
                        </div>
                    );
                })}
            </TreeShell>
        </div>
    );
}
