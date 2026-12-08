import React, { useState } from 'react';

import { CheckboxField, Notice } from '@masilia-admin-kit';

import { t } from '../menus/messages';
import { PlacementTree } from './PlacementTree';
import { initialPlacements, placementOf, serialize, toggleMenu } from './placement';
import type { Options, Placement } from './placement';

interface Props {
    options: Options;
    /** The input holds what the editor chose: this is told every time it changes */
    onChange: (value: string) => void;
}

/**
 * The menus a page appears in, in the form of the page: a checkbox per menu, and for a ticked one the tree of the menu with the page in it,
 * dragged to the place it should have. It starts from where the page is in the menus now; it writes nothing until the editor changes something.
 */
export function MenuPlacementField({ options, onChange }: Props): React.ReactElement {
    const [placements, setPlacements] = useState<Placement[]>(() => initialPlacements(options));

    const apply = (next: Placement[]): void => {
        setPlacements(next);
        onChange(serialize(next));
    };

    if (options.menus.length === 0) {
        return <Notice>{t('field.none_menus')}</Notice>;
    }

    return (
        <div className="masilia-menu-placement__list">
            {!options.editable && <Notice>{t('field.read_only', { language: options.language })}</Notice>}
            {options.menus.map((menu) => {
                const placement = placementOf(placements, menu.id);

                return (
                    <div key={menu.id} className="masilia-menu-placement__menu">
                        <CheckboxField label={menu.name} checked={placement !== undefined} disabled={!options.editable} onChange={(on) => apply(toggleMenu(placements, menu, on))} />
                        {placement !== undefined && (
                            <PlacementTree menu={menu} placements={placements} label={options.label} editable={options.editable} onChange={apply} />
                        )}
                    </div>
                );
            })}
        </div>
    );
}
