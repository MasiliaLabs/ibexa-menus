import { useCallback, useEffect, useState } from 'react';

import type { Api } from './api';
import type { ListData } from './types';

export interface MenusState {
    data: ListData | null;
    loading: boolean;
    failed: boolean;
    reload: () => Promise<void>;
}

/** The menus with the types, the languages and what the user may do, loaded once and again after a change. */
export function useMenus(api: Api): MenusState {
    const [data, setData] = useState<ListData | null>(null);
    const [loading, setLoading] = useState(true);
    const [failed, setFailed] = useState(false);

    const reload = useCallback(async (): Promise<void> => {
        const result = await api.list();
        if (result.ok) {
            setData(result.data);
            setFailed(false);
        } else {
            setFailed(true);
        }
        setLoading(false);
    }, [api]);

    useEffect(() => {
        void reload();
    }, [reload]);

    return { data, loading, failed, reload };
}
