import React, { useEffect, useRef, useState } from 'react';

import { IconSvg, Muted, SearchInput, Spinner } from '@masilia-admin-kit';
import { Button, Tag } from '@masilia-admin-kit/ids';

import type { Api } from './api';
import { alreadyIn, DRAG_FORMAT, dragPayload, searchTerm } from './contentTree';
import type { ContentTreeNodeDto, DraggedPage } from './contentTree';
import { t } from './messages';

/** How long the field waits after a key before it asks the server. */
const DEBOUNCE = 300;

interface ContentSearchProps {
    api: Api;
    menuId: number;
    /** The text of the field (the tree below it gives way to the results while there is something to search for) */
    text: string;
    inMenu: ReadonlySet<number>;
    saved: boolean;
    canManage: boolean;
    /** The keyboard's way of dropping a result: it goes to the end of the first level of the menu */
    onAdd: (page: DraggedPage) => void;
}

/** The pages found by name: rows to drag into the menu like the ones of the tree, each with a button for who does not drag. */
export function ContentSearch({ api, menuId, text, inMenu, saved, canManage, onAdd }: ContentSearchProps): React.ReactElement {
    const [results, setResults] = useState<ContentTreeNodeDto[] | null>(null);
    const [failed, setFailed] = useState(false);
    const sequence = useRef(0);
    const term = searchTerm(text);

    useEffect(() => {
        sequence.current += 1;
        const mine = sequence.current;
        if (term === null) {
            setResults(null);

            return undefined;
        }
        setResults(null);
        setFailed(false);
        const timer = window.setTimeout(() => {
            void api.searchContent(menuId, term).then((result) => {
                // An answer to a text that is not the one in the field any more is of no use.
                if (mine !== sequence.current) {
                    return;
                }
                if (result.ok) {
                    setResults(result.data.results);
                } else {
                    setFailed(true);
                }
            });
        }, DEBOUNCE);

        return () => window.clearTimeout(timer);
    }, [api, menuId, term]);

    if (failed) {
        return <p role="alert"><Muted>{t('content.search.failed')}</Muted></p>;
    }
    if (results === null) {
        return <p role="status"><Muted><Spinner label={t('content.loading')} /> {t('content.loading')}</Muted></p>;
    }
    if (results.length === 0) {
        return <p role="status"><Muted>{t('content.search.none')}</Muted></p>;
    }

    return (
        <ul className="masilia-menus-search" aria-label={t('content.title')}>
            {results.map((node) => (
                <li
                    key={node.locationId}
                    className="masilia-menus-search__row"
                    draggable={canManage}
                    onDragStart={(event) => {
                        event.dataTransfer.setData(DRAG_FORMAT, dragPayload([node]));
                        event.dataTransfer.effectAllowed = 'copy';
                    }}
                >
                    {canManage ? <span className="masilia-menus-item__handle" aria-hidden="true"><IconSvg name="drag" size="small" /></span> : null}
                    <span className="masilia-menus-item__main">
                        <IconSvg name="file-text" size="small" />
                        <span className="masilia-menus-item__name">{node.name}</span>
                    </span>
                    <span className="masilia-menus-item__badges">
                        {node.hidden ? <Tag type="warning" size="small">{t('badge.hidden')}</Tag> : null}
                        {alreadyIn(node, inMenu, saved) ? <Tag type="info" size="small">{t('content.in_menu')}</Tag> : null}
                    </span>
                    {canManage ? (
                        <Button type="tertiary" size="small" onClick={() => onAdd({ contentId: node.contentId, locationId: node.locationId, name: node.name, hidden: node.hidden })}>
                            <span className="masilia-menus-search__add" title={t('content.search.add', { name: node.name })}>+</span>
                        </Button>
                    ) : null}
                </li>
            ))}
        </ul>
    );
}

/** The field above the content tree. */
export function ContentSearchField({ value, onChange }: { value: string; onChange: (value: string) => void }): React.ReactElement {
    return <SearchInput value={value} onChange={onChange} placeholder={t('content.search')} clearLabel={t('content.search.clear')} />;
}
