import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';

import { Alert, ConfirmDialog, DropdownField, FormStack, Muted, Notice, Section, Spinner, TextField } from '@masilia-admin-kit';
import { messageFor, notify, openUdw, udwHost } from '@masilia-admin-kit/lib';
import type { FieldProblem } from '@masilia-admin-kit/lib';
import { Button } from '@masilia-admin-kit/ids';

import { isVersionConflict } from './api';
import type { Api } from './api';
import { ContentTree } from './ContentTree';
import type { DraggedPage } from './contentTree';
import { HistoryPanel } from './HistoryPanel';
import { ItemPanel } from './ItemPanel';
import { t } from './messages';
import { MenuTree } from './MenuTree';
import type { RowAction } from './MenuTree';
import { addNode, ancestorKeys, brokenItems, count, createNode, descendantCount, displayName, dropMove, dropPages, find, fromApi, indent, keyAfterSave, moveBy, nodeAtPath, outdent, removeNode, signature, toPayload, updateNode, validate } from './tree';
import type { DropPlace, Issue } from './tree';
import { editorLanguages, headerOf, languageNames, reachOf, scopeOptions, scopeValue, untranslatedItems, withScope } from './scopes';
import type { Kind, LanguageDto, ListData, MenuDto, MenuHeader, MenuNode, TreeData } from './types';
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
    const [header, setHeader] = useState<MenuHeader>({ name: '', type: null, scope: null, rootLocationId: null });
    const [menu, setMenu] = useState<MenuDto | null>(null);
    const [baseline, setBaseline] = useState('');
    const [selected, setSelected] = useState<string | null>(null);
    const [expanded, setExpanded] = useState<string[]>([]);
    const [language, setLanguage] = useState(data.languages[0]?.code ?? 'eng-GB');
    // The languages of the menu as the server gave them, and the scope and location they were worked out for.
    const [served, setServed] = useState<{ languages: LanguageDto[]; scope: string | null; root: number | null }>({ languages: data.languages, scope: null, root: null });
    const [busy, setBusy] = useState(false);
    const [problems, setProblems] = useState<FieldProblem[]>([]);
    const [conflict, setConflict] = useState(false);
    const [attempted, setAttempted] = useState(false);
    const [removing, setRemoving] = useState<string | null>(null);
    const sequence = useRef(0);

    // The languages of the menu: those the server gave for the scope it was loaded with; once the scope is changed on the page, those of the new one.
    const languages = useMemo(
        () => (header.scope === served.scope && header.rootLocationId === served.root ? served.languages : editorLanguages(data.scopes, header.scope, nodes, data.languages)),
        [header.scope, header.rootLocationId, served, data.scopes, data.languages, nodes],
    );
    // What the siteaccesses of the scope would leave out for want of a name in their language: said on the row, as it is typed.
    const untranslated = useMemo(() => untranslatedItems(nodes, reachOf(data.scopes, header), data.chains), [nodes, data.scopes, data.chains, header]);
    const activeLanguage = languages.some((option) => option.code === language) ? language : (languages[0]?.code ?? language);

    const apply = useCallback((tree: TreeData, keepSelected: string | null): void => {
        const next = fromApi(tree.items);
        setExpanded(withChildren(next));
        const nextHeader = headerOf(tree.menu);
        setNodes(next);
        setHeader(nextHeader);
        setMenu(tree.menu);
        setBaseline(signature(next, nextHeader));
        setServed({ languages: tree.languages, scope: nextHeader.scope, root: nextHeader.rootLocationId });
        setLoaded({ version: tree.version });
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

    const canManage = menu !== null && menu.canManage;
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

    const broken = useMemo(() => brokenItems(nodes), [nodes]);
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

    /** The first item whose page is gone or hidden is opened and selected. */
    const showBroken = (): void => {
        const first = broken[0];
        if (first === undefined) {
            return;
        }
        setExpanded((current) => [...new Set([...current, ...ancestorKeys(nodes, first.key)])]);
        setSelected(first.key);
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
            {broken.length > 0 ? (
                <Alert
                    type="warning"
                    title={t('editor.broken.title', { count: broken.length })}
                    subtitle={t('editor.broken.text')}
                    actions={<Button type="secondary" size="small" onClick={showBroken}>{t('editor.broken.show')}</Button>}
                />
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
                    <DropdownField
                        label={t('field.scope')}
                        hint={`${menu !== null && menu.scope === null && menu.rootLocationId !== null ? t('field.scope.hint_legacy') : t('field.scope.hint')} ${t('field.scope.languages', { languages: languageNames(languages) })}`}
                        value={scopeValue(header)}
                        options={scopeOptions(data.scopes, menu, t)}
                        disabled={!canManage}
                        error={messageFor(headerProblems, 'menu.scope')}
                        onChange={(value) => setHeader(withScope(header, value, menu?.rootLocationId ?? null))}
                    />
                </FormStack>
            </Section>

            <Section title={t('editor.history')} open={false}>
                <HistoryPanel
                    api={api}
                    menuId={menuId}
                    version={loaded.version}
                    canManage={canManage}
                    dirty={dirty}
                    onRestored={(restored) => {
                        apply(restored, null);
                        setProblems([]);
                        setConflict(false);
                        setAttempted(false);
                    }}
                    onConflict={() => setConflict(true)}
                />
            </Section>

            <div className="masilia-menus-editor__bar">
                <h2 className="masilia-menus-editor__heading">{t('editor.items')} <Muted>({count(nodes)})</Muted></h2>
                <div className="masilia-menus-editor__actions">
                    <a className="ibexa-btn ibexa-btn--secondary ibexa-btn--small" href={api.exportUrl(menuId)} title={t('editor.export.title')}>{t('editor.export')}</a>
                    {canManage ? (
                        <>
                            <Button type="secondary" size="small" icon="link" onClick={() => add('link', null)}>{t('editor.add_link')}</Button>
                            <Button type="secondary" size="small" icon="folder" onClick={() => add('container', null)}>{t('editor.add_group')}</Button>
                            <Button type="secondary" size="small" icon="file-text" onClick={() => addContent(null)}>{t('editor.add_content')}</Button>
                        </>
                    ) : null}
                </div>
            </div>

            <div className="masilia-menus-editor__body">
                <aside className="masilia-menus-editor__content">
                    <ContentTree api={api} menuId={menuId} menuNodes={nodes} saved={!dirty} canManage={canManage} onAddPage={(page) => addPages([page], { parentKey: null, index: null })} />
                </aside>
                <div className="masilia-menus-editor__tree">
                    <MenuTree
                        nodes={nodes}
                        expanded={expanded}
                        onExpandedChange={setExpanded}
                        selectedKey={selected}
                        language={activeLanguage}
                        problems={problemKeys}
                        untranslated={untranslated}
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
                                languages={languages}
                                language={activeLanguage}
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
