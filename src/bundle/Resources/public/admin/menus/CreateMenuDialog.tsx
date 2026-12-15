import React, { useState } from 'react';

import { Dialog, DropdownField, FormError, FormStack, TextField } from '@masilia-admin-kit';
import { messageFor, notify } from '@masilia-admin-kit/lib';
import type { FieldProblem } from '@masilia-admin-kit/lib';
import { Button } from '@masilia-admin-kit/ids';

import { editHref } from './api';
import type { Api } from './api';
import { t } from './messages';
import { EVERY_SITE, languageNames, scopeOptions } from './scopes';
import type { ListData } from './types';

interface CreateMenuDialogProps {
    api: Api;
    data: ListData;
    editUrl: string;
    onClose: () => void;
}

/** A new menu: its name, what it is for, and the site it is for. It is created empty and opens in the editor to be filled. */
export function CreateMenuDialog({ api, data, editUrl, onClose }: CreateMenuDialogProps): React.ReactElement {
    const [name, setName] = useState('');
    const [type, setType] = useState('');
    const [scope, setScope] = useState(EVERY_SITE);
    const [busy, setBusy] = useState(false);
    const [problems, setProblems] = useState<FieldProblem[]>([]);
    const [error, setError] = useState<string | undefined>(undefined);

    // What the chosen scope is written in: the dialog says it before the menu is made, so that nobody finds out in the editor.
    const chosen = data.scopes.find((choice) => (choice.id ?? EVERY_SITE) === scope);
    const scopeHint = chosen === undefined || chosen.languages.length === 0 ? t('field.scope.hint') : `${t('field.scope.hint')} ${t('field.scope.languages', { languages: languageNames(chosen.languages) })}`;

    const submit = async (): Promise<void> => {
        setBusy(true);
        const result = await api.create({ name: name.trim(), type: type === '' ? null : type, scope: scope === EVERY_SITE ? null : scope, rootLocationId: null });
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
                <DropdownField
                    label={t('field.scope')}
                    hint={scopeHint}
                    value={scope}
                    options={scopeOptions(data.scopes, null, t)}
                    error={messageFor(problems, 'menu.scope')}
                    onChange={setScope}
                />
                {error !== undefined ? <FormError>{error}</FormError> : null}
            </FormStack>
        </Dialog>
    );
}
