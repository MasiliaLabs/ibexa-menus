/** One line of the history of a menu, as the API gives it. */
export interface RevisionDto {
    id: number;
    createdAt: string;
    userId: number | null;
    userName: string | null;
    summary: RevisionSummaryDto;
    /** The state of the menu before the history began: nobody saved it */
    baseline: boolean;
    /** The menu is in this state now */
    current: boolean;
}

export interface RevisionSummaryDto {
    added: number;
    removed: number;
    moved: number;
    changed: number;
    header: boolean;
}

type Translate = (key: string, params?: Record<string, string | number>) => string;

/** What a save changed, in a few words: "2 added, 1 moved, settings changed". */
export function summaryText(revision: RevisionDto, t: Translate): string {
    if (revision.baseline) {
        return t('history.baseline');
    }
    const { added, removed, moved, changed, header } = revision.summary;
    const parts = [
        added > 0 ? t('history.added', { count: added }) : null,
        removed > 0 ? t('history.removed', { count: removed }) : null,
        moved > 0 ? t('history.moved', { count: moved }) : null,
        changed > 0 ? t('history.changed', { count: changed }) : null,
        header ? t('history.header') : null,
    ].filter((part): part is string => part !== null);

    return parts.join(', ');
}

/** Who saved it: the name, else the number of the user (one that is gone), else nobody (the baseline). */
export function authorText(revision: RevisionDto, t: Translate): string {
    if (revision.userId === null) {
        return '—';
    }

    return revision.userName ?? t('history.user_unknown', { id: revision.userId });
}

/** The date of a revision in the language of the page (the browser's own when the page has none). */
export function whenText(iso: string, locale?: string): string {
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) {
        return iso;
    }

    try {
        return new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' }).format(date);
    } catch {
        return date.toISOString();
    }
}
