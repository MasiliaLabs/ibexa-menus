import React, { useMemo, useState } from 'react';

import { ConfirmDialog, ContextButton, ContextSlot, DataTable, FilterCard, FilterSelect, FormError, IconButton, Muted, SearchInput, TableHeader } from '@masilia-admin-kit';
import type { Column } from '@masilia-admin-kit';
import { notify } from '@masilia-admin-kit/lib';
import { Button } from '@masilia-admin-kit/ids';

import { editHref } from './api';
import type { Api } from './api';
import { CreateMenuDialog } from './CreateMenuDialog';
import { t } from './messages';
import { menuScopeLabel } from './scopes';
import type { ListData, MenuDto } from './types';

interface MenuListProps {
    api: Api;
    data: ListData;
    editUrl: string;
    onChanged: () => void;
}

/** Whether a menu matches what was typed in the search box: its name, type, site or siteaccess. */
export function matches(menu: MenuDto, label: string, query: string): boolean {
    const needle = query.trim().toLowerCase();

    return needle === '' || [menu.name, label, menu.scope ?? '', menu.root?.name ?? ''].some((text) => text.toLowerCase().includes(needle));
}

export function MenuList({ api, data, editUrl, onChanged }: MenuListProps): React.ReactElement {
    const [query, setQuery] = useState('');
    const [type, setType] = useState('');
    const [selected, setSelected] = useState<ReadonlySet<string>>(new Set());
    const [creating, setCreating] = useState(false);
    const [pending, setPending] = useState<MenuDto[] | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | undefined>(undefined);

    const labelOf = (menu: MenuDto): string => data.types.find((option) => option.id === menu.type)?.label ?? menu.type ?? '';
    const shown = useMemo(
        () => data.menus.filter((menu) => (type === '' || menu.type === type) && matches(menu, data.types.find((option) => option.id === menu.type)?.label ?? menu.type ?? '', query)),
        [data.menus, data.types, type, query],
    );

    const remove = async (): Promise<void> => {
        if (pending === null) {
            return;
        }
        setBusy(true);
        let done = 0;
        for (const menu of pending) {
            const result = await api.remove(menu.id);
            if (!result.ok) {
                setBusy(false);
                setError(result.message);
                if (done > 0) {
                    onChanged();
                }

                return;
            }
            done += 1;
        }
        setBusy(false);
        setPending(null);
        setError(undefined);
        setSelected(new Set());
        notify('success', pending.length === 1 ? t('flash.deleted') : t('flash.deleted_many', { count: pending.length }));
        onChanged();
    };

    const ask = (menus: MenuDto[]): void => {
        setError(undefined);
        setPending(menus);
    };

    const columns: Column<MenuDto>[] = [
        {
            key: 'name',
            header: t('column.name'),
            render: (menu) => <a href={editHref(editUrl, menu.id)}><strong>{menu.name}</strong></a>,
        },
        { key: 'type', header: t('column.type'), render: (menu) => (menu.type === null ? <Muted>{t('type.none')}</Muted> : labelOf(menu)) },
        {
            key: 'scope',
            header: t('column.scope'),
            render: (menu) => {
                const label = menuScopeLabel(menu, data.scopes, t);

                return menu.scope === null && menu.rootLocationId === null ? <Muted>{label}</Muted> : (
                    <>{label}{menu.root !== null ? <><br /><Muted>{menu.root.name}</Muted></> : null}</>
                );
            },
        },
        { key: 'items', header: t('column.items'), center: true, render: (menu) => menu.itemCount },
        {
            key: 'actions',
            header: <span className="masilia-kit-sr-only">{t('column.actions')}</span>,
            actions: true,
            render: (menu) => (
                <>
                    <IconButton icon="edit" label={t('action.edit', { name: menu.name })} onClick={() => window.location.assign(editHref(editUrl, menu.id))} />
                    {menu.canManage ? <IconButton icon="trash" label={t('action.delete', { name: menu.name })} onClick={() => ask([menu])} /> : null}
                </>
            ),
        },
    ];

    return (
        <section className="masilia-menus-list">
            {/* Creating is an action of the page, in the context menu of the admin (the page template draws its item), as in the admin's own lists */}
            {data.canManage ? (
                <ContextSlot name="create">
                    <ContextButton variant="primary" icon="create" onClick={() => setCreating(true)}>{t('list.new')}</ContextButton>
                </ContextSlot>
            ) : null}
            <FilterCard search={<SearchInput value={query} onChange={setQuery} placeholder={t('list.search')} clearLabel={t('list.search.clear')} />}>
                <FilterSelect
                    label={t('list.filter.type')}
                    value={type}
                    onChange={setType}
                    emptyLabel={t('list.filter.all')}
                    options={data.types.map((option) => ({ value: option.id, label: option.label }))}
                />
            </FilterCard>

            <TableHeader
                headline={t('list.title')}
                count={shown.length}
                actions={data.canManage ? (
                    <ContextButton
                        variant="ghost"
                        icon="trash"
                        disabled={selected.size === 0}
                        onClick={() => ask(data.menus.filter((menu) => menu.canManage && selected.has(String(menu.id))))}
                    >
                        {t('action.delete_selected')}
                    </ContextButton>
                ) : undefined}
            />
            <DataTable
                columns={columns}
                rows={shown}
                label={t('list.title')}
                rowKey={(menu) => String(menu.id)}
                selection={data.canManage ? { selected, onChange: setSelected, rowLabel: (menu) => t('select.row', { name: menu.name }), allLabel: t('select.all') } : undefined}
                empty={data.menus.length === 0
                    ? { info: t('list.empty'), action: data.canManage ? <Button type="secondary" size="small" onClick={() => setCreating(true)}>{t('list.new')}</Button> : undefined }
                    : { info: t('list.none_found') }}
            />

            {creating ? <CreateMenuDialog api={api} data={data} editUrl={editUrl} onClose={() => setCreating(false)} /> : null}
            {pending !== null ? (
                <ConfirmDialog
                    title={pending.length === 1 ? t('confirm.delete.title', { name: pending[0].name }) : t('confirm.delete.title_many', { count: pending.length })}
                    confirmLabel={t('action.confirm_delete')}
                    cancelLabel={t('action.cancel')}
                    danger
                    busy={busy}
                    onConfirm={() => void remove()}
                    onCancel={() => setPending(null)}
                >
                    <p>{pending.length === 1 ? t('confirm.delete.text') : t('confirm.delete.text_many')}</p>
                    {error !== undefined ? <FormError>{error}</FormError> : null}
                </ConfirmDialog>
            ) : null}
        </section>
    );
}
