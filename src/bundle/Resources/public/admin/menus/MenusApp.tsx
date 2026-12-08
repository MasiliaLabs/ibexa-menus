import React, { useMemo } from 'react';

import { AdminProviders, Alert, Muted, Spinner } from '@masilia-admin-kit';
import { createApi } from './api';
import { MenuEditor } from './MenuEditor';
import { MenuList } from './MenuList';
import { t } from './messages';
import type { Udw } from './udw';
import { useMenus } from './useMenus';

interface MenusAppProps {
    /** The address of the `list` route of the API, as the page's siteaccess builds it */
    apiUrl: string;
    /** The page of the menu 0: the app puts the id of a menu in it */
    editUrl: string;
    listUrl: string;
    /** The menu to edit; null for the list */
    menuId: number | null;
    udw: Udw;
}

/** The menus page: the list of the menus, and the editor of one (a tree to arrange and the panel of the item chosen). */
export function MenusApp({ apiUrl, editUrl, listUrl, menuId, udw }: MenusAppProps): React.ReactElement {
    const api = useMemo(() => createApi((input, init) => window.fetch(input, init), t('ui.failed'), apiUrl), [apiUrl]);
    const { data, loading, failed, reload } = useMenus(api);

    let body: React.ReactElement;
    if (loading) {
        body = <p role="status"><Muted><Spinner label={t('ui.loading')} /> {t('ui.loading')}</Muted></p>;
    } else if (failed || data === null) {
        body = <Alert type="error" title={t('ui.load_failed')} />;
    } else if (menuId === null) {
        body = <MenuList api={api} data={data} editUrl={editUrl} udw={udw} onChanged={() => void reload()} />;
    } else {
        body = <MenuEditor api={api} menuId={menuId} data={data} listUrl={listUrl} udw={udw} />;
    }

    return <AdminProviders t={t} className="masilia-menus-react">{body}</AdminProviders>;
}
