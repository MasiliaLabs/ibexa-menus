import React, { useState } from 'react';

import { Dialog, DropdownField, FormError, FormStack, TextField, UdwPicker } from '@masilia-admin-kit';
import type { PickedView } from '@masilia-admin-kit';
import { messageFor, notify } from '@masilia-admin-kit/lib';
import type { FieldProblem } from '@masilia-admin-kit/lib';
import { Button } from '@masilia-admin-kit/ids';

import { editHref } from './api';
import type { Api } from './api';
import { t } from './messages';
import type { ListData } from './types';
import type { Udw } from './udw';

interface CreateMenuDialogProps {
    api: Api;
    data: ListData;
    editUrl: string;
    udw: Udw;
    onClose: () => void;
}

/** A new menu: its name, what it is for, and the site it belongs to. It is created empty and opens in the editor to be filled. */
export function CreateMenuDialog({ api, data, editUrl, udw, onClose }: CreateMenuDialogProps): React.ReactElement {
    const [name, setName] = useState('');
    const [type, setType] = useState('');
    const [root, setRoot] = useState<PickedView | null>(null);
    const [busy, setBusy] = useState(false);
    const [problems, setProblems] = useState<FieldProblem[]>([]);
    const [error, setError] = useState<string | undefined>(undefined);

    const submit = async (): Promise<void> => {
        setBusy(true);
        const result = await api.create({ name: name.trim(), type: type === '' ? null : type, rootLocationId: root === null ? null : root.id });
        setBusy(false);
        if (result.ok) {
            notify('success', t('flash.created', { name: result.data.menu.name }));
            window.location.assign(editHref(editUrl, result.data.menu.id));

            return;
        }
        setProblems(result.problems);
        setError(result.problems.length === 0 ? result.message : undefined);
    };

    return (
        <Dialog
            title={t('create.title')}
            variant="panel"
            onClose={onClose}
            closeLabel={t('action.cancel')}
            footer={(
                <>
                    <Button type="primary" disabled={busy || name.trim() === ''} onClick={() => void submit()}>{t('action.create')}</Button>
                    <Button type="tertiary" disabled={busy} onClick={onClose}>{t('action.cancel')}</Button>
                </>
            )}
        >
            <FormStack>
                <TextField label={t('field.name')} hint={t('field.name.hint')} value={name} required autoFocus error={messageFor(problems, 'menu.name')} onChange={setName} />
                <DropdownField
                    label={t('field.type')}
                    hint={t('field.type.hint')}
                    value={type}
                    emptyLabel={t('type.none')}
                    options={data.types.map((option) => ({ value: option.id, label: option.label }))}
                    error={messageFor(problems, 'menu.type')}
                    onChange={setType}
                />
                <UdwPicker
                    label={t('field.root')}
                    hint={t('field.root.hint')}
                    config={udw.root}
                    title={t('field.root.title')}
                    value={root}
                    error={messageFor(problems, 'menu.rootLocationId')}
                    chooseLabel={t('field.picker.choose')}
                    changeLabel={t('field.picker.change')}
                    clearLabel={t('field.picker.clear')}
                    emptyLabel={t('field.picker.empty')}
                    unavailableLabel={t('field.picker.unavailable')}
                    onPick={(picked) => setRoot({ id: picked.id, name: picked.name, path: [] })}
                    onClear={() => setRoot(null)}
                />
                {error !== undefined ? <FormError>{error}</FormError> : null}
            </FormStack>
        </Dialog>
    );
}
