import React from 'react';

import { DropdownField, FormStack, Muted, Notice, Tabs, TextField, ToggleField, UdwPicker } from '@masilia-admin-kit';
import { Button } from '@masilia-admin-kit/ids';

import { t } from './messages';
import { displayName } from './tree';
import type { Issue } from './tree';
import type { LanguageDto, MenuNode } from './types';
import type { Udw } from './udw';

interface ItemPanelProps {
    node: MenuNode;
    languages: readonly LanguageDto[];
    language: string;
    onLanguage: (code: string) => void;
    /** What is wrong with the item, shown once the person tried to save */
    issues: readonly Issue[];
    canManage: boolean;
    udw: Udw;
    onChange: (patch: Partial<Omit<MenuNode, 'key' | 'children'>>) => void;
    onDelete: () => void;
}

/** The item chosen in the tree: its text in each language, its address, where it opens, whether it shows, and the page it points to. */
export function ItemPanel({ node, languages, language, onLanguage, issues, canManage, udw, onChange, onDelete }: ItemPanelProps): React.ReactElement {
    const isContent = node.kind === 'content';
    const nameIssue = issues.some((issue) => issue.field === 'name');
    const urlIssue = (code: string): boolean => issues.some((issue) => issue.field === 'url' && issue.language === code);

    const tabs = languages.map((language_) => ({
        id: language_.code,
        label: language_.name,
        content: (
            <FormStack>
                <TextField
                    label={isContent ? t('item.label') : t('item.name')}
                    hint={isContent ? t('item.label.hint') : undefined}
                    placeholder={isContent ? (node.content?.name ?? '') : undefined}
                    value={node.name[language_.code] ?? ''}
                    required={!isContent}
                    readOnly={!canManage}
                    error={nameIssue && !isContent && language_.code === languages[0]?.code ? t('error.name_required') : undefined}
                    onChange={(text) => onChange({ name: { ...node.name, [language_.code]: text } })}
                />
                {node.kind === 'link' ? (
                    <TextField
                        label={t('item.url')}
                        hint={t('item.url.hint')}
                        value={node.url[language_.code] ?? ''}
                        readOnly={!canManage}
                        inputMode="url"
                        error={urlIssue(language_.code) ? t('error.url') : undefined}
                        onChange={(text) => onChange({ url: { ...node.url, [language_.code]: text } })}
                    />
                ) : null}
            </FormStack>
        ),
    }));

    return (
        <section className="masilia-menus-panel" aria-label={t('item.title')}>
            <h3 className="masilia-menus-panel__title">{displayName(node, language) || t('tree.untitled')} <Muted>{t(`kind.${node.kind}`)}</Muted></h3>
            {isContent ? (
                <>
                    <UdwPicker
                        label={t('item.content')}
                        config={udw.content}
                        title={t('editor.udw.title')}
                        value={node.content === null ? null : { id: node.content.locationId ?? node.content.id, name: node.content.name ?? `#${node.content.id}`, path: [] }}
                        error={issues.some((issue) => issue.field === 'content') ? t('error.content') : undefined}
                        disabled={!canManage}
                        required
                        chooseLabel={t('field.picker.choose')}
                        changeLabel={t('field.picker.change')}
                        clearLabel={t('field.picker.clear')}
                        emptyLabel={t('field.picker.empty')}
                        unavailableLabel={t('field.picker.unavailable')}
                        onPick={(picked) => onChange({ content: { id: picked.contentId, name: picked.name, locationId: picked.id, available: true, hidden: false } })}
                    />
                    {node.content !== null && !node.content.available ? <Notice icon="warning">{t('item.content.unavailable')}</Notice> : null}
                    {node.content !== null && node.content.available && node.content.hidden ? <Notice icon="warning">{t('item.content.hidden')}</Notice> : null}
                </>
            ) : null}

            <Tabs label={t('item.language')} tabs={tabs} active={language} onChange={onLanguage} keepMounted />

            <FormStack>
                {node.kind !== 'container' ? (
                    <DropdownField
                        label={t('item.target')}
                        value={node.target ?? ''}
                        options={[{ value: '_self', label: t('item.target.same') }, { value: '_blank', label: t('item.target.blank') }]}
                        emptyLabel={t('item.target.same')}
                        disabled={!canManage}
                        onChange={(target) => onChange({ target: target === '' || target === '_self' ? null : target })}
                    />
                ) : null}
                <ToggleField label={t('item.active')} checked={node.active} onLabel={t('item.active.on')} offLabel={t('item.active.off')} disabled={!canManage} onChange={(active) => onChange({ active })} />
            </FormStack>

            {canManage ? <Button type="tertiary" icon="trash" onClick={onDelete}>{t('item.delete')}</Button> : null}
        </section>
    );
}
