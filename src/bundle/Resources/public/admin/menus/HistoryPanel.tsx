import React, { useCallback, useEffect, useState } from 'react';

import { Alert, ConfirmDialog, Muted, Spinner } from '@masilia-admin-kit';
import { notify } from '@masilia-admin-kit/lib';
import { Button } from '@masilia-admin-kit/ids';

import { isVersionConflict } from './api';
import type { Api } from './api';
import { authorText, summaryText, whenText } from './history';
import type { RevisionDto } from './history';
import { t } from './messages';
import type { SavedData } from './types';

interface HistoryPanelProps {
    api: Api;
    menuId: number;
    /** The version of the menu that the editor read: a save changes it, and the list is read again */
    version: string;
    canManage: boolean;
    /** There are changes that are not saved: a restore would lose them */
    dirty: boolean;
    onRestored: (data: SavedData) => void;
    onConflict: () => void;
}

/** What was saved in the menu, newest first, with a button to put an earlier state back. */
export function HistoryPanel({ api, menuId, version, canManage, dirty, onRestored, onConflict }: HistoryPanelProps): React.ReactElement {
    const [revisions, setRevisions] = useState<RevisionDto[] | null>(null);
    const [failed, setFailed] = useState(false);
    const [asking, setAsking] = useState<RevisionDto | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const load = useCallback(async (): Promise<void> => {
        const result = await api.revisions(menuId);
        if (result.ok) {
            setRevisions(result.data.revisions);
            setFailed(false);
        } else {
            setFailed(true);
        }
    }, [api, menuId]);

    // The version changes with each save (and each restore): the list follows.
    useEffect(() => {
        void load();
    }, [load, version]);

    const restore = async (revision: RevisionDto): Promise<void> => {
        setBusy(true);
        const result = await api.restore(menuId, revision.id, version);
        setBusy(false);
        setAsking(null);
        if (result.ok) {
            setError(null);
            onRestored(result.data);
            notify('success', t('history.restored'));

            return;
        }
        if (isVersionConflict(result)) {
            onConflict();

            return;
        }
        setError(result.message);
    };

    if (failed) {
        return <Alert type="error" title={t('history.load_failed')} />;
    }
    if (revisions === null) {
        return <p role="status"><Muted><Spinner label={t('ui.loading')} /> {t('ui.loading')}</Muted></p>;
    }
    if (revisions.length === 0) {
        return <Muted>{t('history.empty')}</Muted>;
    }

    const locale = document.documentElement.lang || undefined;

    return (
        <div className="masilia-menus-history">
            {error !== null ? <Alert type="error" title={error} /> : null}
            {canManage && dirty ? <p><Muted>{t('history.restore.save_first')}</Muted></p> : null}
            <table className="masilia-menus-history__table">
                <thead>
                    <tr>
                        <th scope="col">{t('history.when')}</th>
                        <th scope="col">{t('history.who')}</th>
                        <th scope="col">{t('history.what')}</th>
                        <th scope="col"><span className="masilia-menus-history__sr">{t('column.actions')}</span></th>
                    </tr>
                </thead>
                <tbody>
                    {revisions.map((revision) => (
                        <tr key={revision.id} aria-current={revision.current ? 'true' : undefined}>
                            <td>{whenText(revision.createdAt, locale)}</td>
                            <td>{authorText(revision, t)}</td>
                            <td>{summaryText(revision, t)}</td>
                            <td className="masilia-menus-history__action">
                                {revision.current
                                    ? <Muted>{t('history.current')}</Muted>
                                    : canManage ? <Button type="tertiary" size="small" disabled={dirty || busy} onClick={() => setAsking(revision)}>{t('history.restore')}</Button> : null}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>

            {asking !== null ? (
                <ConfirmDialog
                    title={t('history.restore.title', { when: whenText(asking.createdAt, locale) })}
                    confirmLabel={t('history.restore')}
                    cancelLabel={t('action.cancel')}
                    onConfirm={() => void restore(asking)}
                    onCancel={() => setAsking(null)}
                >
                    <p>{t('history.restore.text')}</p>
                </ConfirmDialog>
            ) : null}
        </div>
    );
}
