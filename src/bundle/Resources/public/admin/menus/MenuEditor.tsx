import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';

import { Alert, ConfirmDialog, DropdownField, FormStack, Muted, Notice, Section, Spinner, TextField, UdwPicker } from '@masilia-admin-kit';
import type { PickedView } from '@masilia-admin-kit';
import { messageFor, notify, openUdw, udwHost } from '@masilia-admin-kit/lib';
import type { FieldProblem } from '@masilia-admin-kit/lib';
import { Button } from '@masilia-admin-kit/ids';

import { isVersionConflict } from './api';
import type { Api } from './api';
import { ContentTree } from './ContentTree';
import type { DraggedPage } from './contentTree';
import { ItemPanel } from './ItemPanel';
import { t } from './messages';
import { MenuTree } from './MenuTree';
import type { RowAction } from './MenuTree';
import { addNode, count, createNode, descendantCount, displayName, dropMove, dropPages, find, fromApi, indent, keyAfterSave, moveBy, nodeAtPath, outdent, removeNode, signature, toPayload, updateNode, validate } from './tree';
import type { DropPlace, Issue } from './tree';
import type { Kind, ListData, MenuHeader, MenuNode, TreeData } from './types';
import type { Udw } from './udw';

interface MenuEditorProps {
    api: Api;
    menuId: number;
    data: ListData;
    listUrl: string;
    udw: Udw;
}

interface Loaded {
    version: string;
    root: PickedView | null;
}

/** The keys of the items that have something under them: a menu opens with all of them open. */
function withChildren(nodes: readonly MenuNode[]): string[] {
    return nodes.flatMap((node) => (node.children.length > 0 ? [node.key, ...withChildren(node.children)] : []));
}

/** The editor of one menu: the settings of the menu, the tree of its items, and the panel of the item chosen. It saves the whole tree at once. */
export function MenuEditor({ api, menuId, data, listUrl, udw }: MenuEditorProps): React.ReactElement {
    const [loaded, setLoaded] = useState<Loaded | null>(null);
    const [loadFailed, setLoadFailed] = useState(false);
    const [nodes, setNodes] = useState<readonly MenuNode[]>([]);
    const [header, setHeader] = useState<MenuHeader>({ name: '', type: null, rootLocationId: null });
    const [rootView, setRootView] = useState<PickedView | null>(null);
    const [baseline, setBaseline] = useState('');
    const [selected, setSelected] = useState<string | null>(null);
    const [expanded, setExpanded] = useState<string[]>([]);
    const [language, setLanguage] = useState(data.languages[0]?.code ?? 'eng-GB');
    const [busy, setBusy] = useState(false);
    const [problems, setProblems] = useState<FieldProblem[]>([]);
    const [conflict, setConflict] = useState(false);
    const [attempted, setAttempted] = useState(false);
    const [removing, setRemoving] = useState<string | null>(null);
    const sequence = useRef(0);
    const canManage = data.canManage;

    const apply = useCallback((tree: TreeData, keepSelected: string | null): void => {
        const next = fromApi(tree.items);
        setExpanded(withChildren(next));
        const nextHeader = { name: tree.menu.name, type: tree.menu.type, rootLocationId: tree.menu.rootLocationId };
        setNodes(next);
        setHeader(nextHeader);
        setRootView(tree.menu.root === null ? null : { id: tree.menu.root.id, name: tree.menu.root.name, path: tree.menu.root.path });
        setBaseline(signature(next, nextHeader));
        setLoaded({ version: tree.version, root: null });
        setSelected(keepSelected !== null && find(next, keepSelected) !== null ? keepSelected : null);
    }, []);

    const load = useCallback(async (): Promise<void> => {
        const result = await api.load(menuId);
        if (result.ok) {
            apply(result.data, null);
            setLoadFailed(false);
        } else {
            setLoadFailed(true);
        }
    }, [api, menuId, apply]);

    useEffect(() => {
        void load();
    }, [load]);

    const dirty = loaded !== null && signature(nodes, header) !== baseline;

    // What is not saved is not lost by a click on a link or a closed tab without a word.
    useEffect(() => {
        if (!dirty) {
            return undefined;
        }
        const warn = (event: BeforeUnloadEvent): void => {
            event.preventDefault();
        };
        window.addEventListener('beforeunload', warn);

        return () => window.removeEventListener('beforeunload', warn);
    }, [dirty]);

    const issues = useMemo(() => validate(nodes), [nodes]);
    const headerInvalid = header.name.trim() === '';
    const issuesByKey = useMemo(() => {
        const map = new Map<string, Issue[]>();
        for (const issue of issues) {
            map.set(issue.key, [...(map.get(issue.key) ?? []), issue]);
        }

        return map;
    }, [issues]);
    const problemKeys = useMemo(() => new Set(attempted ? issuesByKey.keys() : []), [attempted, issuesByKey]);

    const newKey = (): string => {
        sequence.current += 1;

        return `new-${sequence.current}`;
    };

    const add = (kind: Kind, parentKey: string | null, init: Partial<Omit<MenuNode, 'key' | 'kind' | 'children'>> = {}): void => {
        const node = createNode(kind, newKey(), init);
        setNodes((current) => addNode(current, node, parentKey));
        open(parentKey);
        setSelected(node.key);
    };

    /** An item is opened so that what was just put under it shows. */
    const open = (key: string | null): void => {
        if (key !== null) {
            setExpanded((current) => (current.includes(key) ? current : [...current, key]));
        }
    };

    /** An item of the tree dropped at a place: it moves, with what is below it. */
    const move = (key: string, place: DropPlace): void => {
        setNodes((current) => dropMove(current, key, place));
        open(place.parentKey);
    };

    /** Pages dragged from the content tree and dropped at a place: each becomes an item of the menu, the first is selected. */
    const addPages = (pages: DraggedPage[], place: DropPlace): void => {
        const result = dropPages(nodes, pages, place, newKey);
        if (result.added.length === 0) {
            return;
        }
        setNodes(result.nodes);
        open(place.parentKey);
        setSelected(result.added[0]);
    };

    /** A page chosen in the content browser becomes an item under a parent (the first level when there is none). */
    const addContent = (parentKey: string | null): void => {
        const host = udwHost();
        if (host === null) {
            notify('error', t('field.picker.unavailable'));

            return;
        }
        openUdw(host, {
            config: udw.content,
            title: t('editor.udw.title'),
            onConfirm: (picked) => add('content', parentKey, { content: { id: picked.contentId, name: picked.name, locationId: picked.id, available: true, hidden: false } }),
        }, (type, props) => React.createElement(type as React.ComponentType<Record<string, unknown>>, props));
    };

    const act = (key: string, action: RowAction): void => {
        switch (action) {
            case 'up':
                setNodes((current) => moveBy(current, key, -1));
                break;
            case 'down':
                setNodes((current) => moveBy(current, key, 1));
                break;
            case 'indent':
                setNodes((current) => indent(current, key));
                break;
            case 'outdent':
                setNodes((current) => outdent(current, key));
                break;
            case 'add_child':
                add('link', key);
                break;
            case 'delete':
                askRemove(key);
                break;
        }
    };

    const askRemove = (key: string): void => {
        const place = find(nodes, key);
        if (place === null) {
            return;
        }
        if (descendantCount(place.node) === 0) {
            doRemove(key);

            return;
        }
        setRemoving(key);
    };

    const doRemove = (key: string): void => {
        setNodes((current) => removeNode(current, key));
        setSelected((current) => (current === key ? null : current));
        setRemoving(null);
    };

    const save = async (): Promise<void> => {
        if (loaded === null) {
            return;
        }
        setAttempted(true);
        if (issues.length > 0 || headerInvalid) {
            setSelected(issues[0]?.key ?? selected);

            return;
        }
        setBusy(true);
        const result = await api.save(menuId, toPayload(nodes, loaded.version, header));
        setBusy(false);
        if (result.ok) {
            apply(result.data, keyAfterSave(selected, result.data.idMap));
            setProblems([]);
            setConflict(false);
            setAttempted(false);
            notify('success', t('flash.saved'));

            return;
        }
        if (isVersionConflict(result)) {
            setConflict(true);
            setProblems([]);

            return;
        }
        setProblems(result.problems.length > 0 ? result.problems : [{ path: '', message: result.message }]);
        const first = result.problems.map((problem) => nodeAtPath(nodes, problem.path)).find((found) => found !== null);
        if (first !== undefined && first !== null) {
            setSelected(first.node.key);
        }
    };

    const discard = async (): Promise<void> => {
        setProblems([]);
        setAttempted(false);
        await load();
    };

    const reload = async (): Promise<void> => {
        setConflict(false);
        await discard();
    };

    if (loadFailed) {
        return <Alert type="error" title={t('ui.load_failed')} />;
    }
    if (loaded === null) {
        return <p role="status"><Muted><Spinner label={t('ui.loading')} /> {t('ui.loading')}</Muted></p>;
    }

    const place = selected === null ? null : find(nodes, selected);
    const removeTarget = removing === null ? null : find(nodes, removing);
    const headerProblems = problems.filter((problem) => problem.path.startsWith('menu.'));
    const otherProblems = problems.filter((problem) => !problem.path.startsWith('menu.'));
    const unattached = (problem: FieldProblem): string => {
        const found = nodeAtPath(nodes, problem.path);

        return found === null ? problem.message : `${displayName(found.node, language) || t('tree.untitled')}: ${problem.message}`;
    };

    return (
        <div className="masilia-menus-editor">
            <p className="masilia-menus-editor__back"><a href={listUrl}>{t('editor.back')}</a></p>

            {conflict ? (
                <Alert
                    type="warning"
                    title={t('editor.conflict.title')}
                    subtitle={t('editor.conflict.text')}
                    actions={<Button type="secondary" size="small" onClick={() => void reload()}>{t('editor.conflict.reload')}</Button>}
                />
            ) : null}
            {otherProblems.length > 0 ? (
                <Alert type="error" title={t('editor.problems')}>
                    <ul>{otherProblems.map((problem) => <li key={`${problem.path}:${problem.message}`}>{unattached(problem)}</li>)}</ul>
                </Alert>
            ) : null}
            {attempted && issues.length > 0 ? <Alert type="error" title={t('editor.issues', { count: new Set(issues.map((issue) => issue.key)).size })} /> : null}

            <Section title={t('editor.settings')} open={headerProblems.length > 0 || (attempted && headerInvalid)}>
                <FormStack>
                    <TextField
                        label={t('field.name')}
                        hint={t('field.name.hint')}
                        value={header.name}
                        required
                        readOnly={!canManage}
                        error={messageFor(headerProblems, 'menu.name') ?? (attempted && headerInvalid ? t('error.name_required') : undefined)}
                        onChange={(name) => setHeader({ ...header, name })}
                    />
                    <DropdownField
                        label={t('field.type')}
                        hint={t('field.type.hint')}
                        value={header.type ?? ''}
                        emptyLabel={t('type.none')}
                        options={[...data.types.map((option) => ({ value: option.id, label: option.label })), ...(header.type !== null && !data.types.some((option) => option.id === header.type) ? [{ value: header.type, label: header.type }] : [])]}
                        disabled={!canManage}
                        error={messageFor(headerProblems, 'menu.type')}
                        onChange={(type) => setHeader({ ...header, type: type === '' ? null : type })}
                    />
                    <UdwPicker
                        label={t('field.root')}
                        hint={t('field.root.hint')}
                        config={udw.root}
                        title={t('field.root.title')}
                        value={header.rootLocationId === null ? null : (rootView ?? { id: header.rootLocationId, name: `#${header.rootLocationId}`, path: [] })}
                        disabled={!canManage}
                        error={messageFor(headerProblems, 'menu.rootLocationId')}
                        chooseLabel={t('field.picker.choose')}
                        changeLabel={t('field.picker.change')}
                        clearLabel={t('field.picker.clear')}
                        emptyLabel={t('field.picker.empty')}
                        unavailableLabel={t('field.picker.unavailable')}
                        onPick={(picked) => {
                            setHeader({ ...header, rootLocationId: picked.id });
                            setRootView({ id: picked.id, name: picked.name, path: [] });
                        }}
                        onClear={() => setHeader({ ...header, rootLocationId: null })}
                    />
                </FormStack>
            </Section>

            <div className="masilia-menus-editor__bar">
                <h2 className="masilia-menus-editor__heading">{t('editor.items')} <Muted>({count(nodes)})</Muted></h2>
                {canManage ? (
                    <div className="masilia-menus-editor__actions">
                        <Button type="secondary" size="small" icon="link" onClick={() => add('link', null)}>{t('editor.add_link')}</Button>
                        <Button type="secondary" size="small" icon="folder" onClick={() => add('container', null)}>{t('editor.add_group')}</Button>
                        <Button type="secondary" size="small" icon="file-text" onClick={() => addContent(null)}>{t('editor.add_content')}</Button>
                    </div>
                ) : null}
            </div>

            <div className="masilia-menus-editor__body">
                <aside className="masilia-menus-editor__content">
                    <ContentTree api={api} menuId={menuId} menuNodes={nodes} saved={!dirty} canManage={canManage} />
                </aside>
                <div className="masilia-menus-editor__tree">
                    <MenuTree
                        nodes={nodes}
                        expanded={expanded}
                        onExpandedChange={setExpanded}
                        selectedKey={selected}
                        language={language}
                        problems={problemKeys}
                        canManage={canManage}
                        onSelect={setSelected}
                        onMove={move}
                        onAddPages={addPages}
                        onAction={act}
                    />
                </div>
                <div className="masilia-menus-editor__panel">
                    {place === null
                        ? <Notice>{t('editor.select_hint')}</Notice>
                        : (
                            <ItemPanel
                                node={place.node}
                                languages={data.languages}
                                language={language}
                                onLanguage={setLanguage}
                                issues={attempted ? (issuesByKey.get(place.node.key) ?? []) : []}
                                canManage={canManage}
                                udw={udw}
                                onChange={(patch) => setNodes((current) => updateNode(current, place.node.key, patch))}
                                onDelete={() => askRemove(place.node.key)}
                            />
                        )}
                </div>
            </div>

            {canManage ? (
                <div className="masilia-menus-editor__footer">
                    <Button type="primary" disabled={busy || !dirty} onClick={() => void save()}>{t('editor.save')}</Button>
                    <Button type="tertiary" disabled={busy || !dirty} onClick={() => void discard()}>{t('editor.discard')}</Button>
                    {dirty ? <Muted>{t('editor.unsaved')}</Muted> : null}
                </div>
            ) : null}

            {removeTarget !== null ? (
                <ConfirmDialog
                    title={t('item.delete.title', { name: displayName(removeTarget.node, language) || t('tree.untitled') })}
                    confirmLabel={t('row.delete')}
                    cancelLabel={t('action.cancel')}
                    danger
                    onConfirm={() => doRemove(removeTarget.node.key)}
                    onCancel={() => setRemoving(null)}
                >
                    <p>{t('item.delete.text', { count: descendantCount(removeTarget.node) })}</p>
                </ConfirmDialog>
            ) : null}
        </div>
    );
}
