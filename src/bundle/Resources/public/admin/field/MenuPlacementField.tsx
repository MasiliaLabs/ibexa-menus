import React, { useRef, useState } from 'react';

import { CheckboxField, Muted, Notice, Spinner } from '@masilia-admin-kit';
import { request } from '@masilia-admin-kit/lib';
import type { Fetcher } from '@masilia-admin-kit/lib';

import { t } from '../menus/messages';
import { PlacementTree } from './PlacementTree';
import { initialPlacements, menuHref, placementOf, readMenu, serialize, toggleMenu } from './placement';
import type { MenuDto, Options, Placement } from './placement';

interface Props {
    options: Options;
    /** The address that gives the items of a menu, written for the menu 0 (the page knows its siteaccess prefix) */
    menuUrl: string;
    /** The input holds what the editor chose: this is told every time it changes */
    onChange: (value: string) => void;
    fetcher?: Fetcher;
}

const defaultFetcher: Fetcher = (input, init) => window.fetch(input, init);

/**
 * The menus a page appears in, in the form of the page: a checkbox per menu, and for a ticked one the tree of the menu with the page in it,
 * dragged to the place it should have. It starts from where the page is in the menus now; it writes nothing until the editor changes something.
 * A menu that came without its items has them fetched when it is ticked.
 */
export function MenuPlacementField({ options, menuUrl, onChange, fetcher = defaultFetcher }: Props): React.ReactElement {
    const [placements, setPlacements] = useState<Placement[]>(() => initialPlacements(options));
    const current = useRef(placements);
    const [fetched, setFetched] = useState<Record<number, MenuDto>>({});
    const [loading, setLoading] = useState<ReadonlySet<number>>(new Set());
    const [failures, setFailures] = useState<Record<number, string>>({});

    const apply = (next: Placement[]): void => {
        current.current = next;
        setPlacements(next);
        onChange(serialize(next));
    };

    const setBusy = (id: number, busy: boolean): void => {
        setLoading((before) => {
            const next = new Set(before);
            if (busy) {
                next.add(id);
            } else {
                next.delete(id);
            }

            return next;
        });
    };

    /** Ticking a menu that has no items yet asks for them first: the place of the page in it depends on them. */
    const tick = async (menu: MenuDto, on: boolean): Promise<void> => {
        if (!on || menu.loaded) {
            apply(toggleMenu(current.current, menu, on));

            return;
        }

        setBusy(menu.id, true);
        setFailures(({ [menu.id]: _gone, ...rest }) => rest);
        const result = await request<unknown>(fetcher, 'GET', menuHref(menuUrl, menu.id, options.language, options.parentContentIds), undefined, t('field.load_failed'));
        setBusy(menu.id, false);
        const full = result.ok ? readMenu(result.data) : null;
        if (!result.ok || full === null) {
            setFailures((before) => ({ ...before, [menu.id]: result.ok ? t('field.load_failed') : result.message }));

            return;
        }
        setFetched((before) => ({ ...before, [menu.id]: full }));
        apply(toggleMenu(current.current, full, true));
    };

    if (options.menus.length === 0) {
        return <Notice>{t('field.none_menus')}</Notice>;
    }

    return (
        <div className="masilia-menu-placement__list">
            {!options.editable && <Notice>{t('field.read_only', { language: options.language })}</Notice>}
            {options.menus.map((offered) => {
                const menu = fetched[offered.id] ?? offered;
                const placement = placementOf(placements, menu.id);
                const editable = options.editable && menu.editable;
                const busy = loading.has(menu.id);
                const failure = failures[menu.id];

                return (
                    <div key={menu.id} className="masilia-menu-placement__menu">
                        {options.editable && !menu.editable && placement !== undefined ? <Notice>{t('field.menu_read_only')}</Notice> : null}
                        <CheckboxField label={menu.name} checked={placement !== undefined} disabled={!editable || busy} onChange={(on) => { void tick(menu, on); }} />
                        {busy ? <p role="status"><Muted><Spinner label={t('field.loading')} /> {t('field.loading')}</Muted></p> : null}
                        {failure !== undefined ? <Notice icon="warning" role="status">{failure}</Notice> : null}
                        {placement !== undefined && (
                            <PlacementTree menu={menu} placements={placements} label={options.label} editable={editable} onChange={apply} />
                        )}
                    </div>
                );
            })}
        </div>
    );
}
