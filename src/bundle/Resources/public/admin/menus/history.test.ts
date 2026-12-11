import assert from 'node:assert/strict';
import { describe, it } from 'node:test';

import { authorText, summaryText, whenText } from './history.ts';
import type { RevisionDto } from './history.ts';

const t = (key: string, params: Record<string, string | number> = {}): string => `${key}${Object.keys(params).length > 0 ? JSON.stringify(params) : ''}`;

function revision(patch: Partial<RevisionDto> = {}): RevisionDto {
    return { id: 1, createdAt: '2026-12-09T10:00:00+00:00', userId: 14, userName: 'Edith', summary: { added: 0, removed: 0, moved: 0, changed: 0, header: false }, baseline: false, current: false, ...patch };
}

describe('summaryText', () => {
    it('says what changed, only what changed, in a fixed order', () => {
        assert.equal(summaryText(revision({ summary: { added: 2, removed: 0, moved: 1, changed: 0, header: true } }), t), 'history.added{"count":2}, history.moved{"count":1}, history.header');
    });

    it('says that the baseline is the state before the history began', () => {
        assert.equal(summaryText(revision({ userId: null, baseline: true }), t), 'history.baseline');
    });
});

describe('authorText', () => {
    it('gives the name, else the number of a user that is gone, else nobody', () => {
        assert.equal(authorText(revision(), t), 'Edith');
        assert.equal(authorText(revision({ userName: null }), t), 'history.user_unknown{"id":14}');
        assert.equal(authorText(revision({ userId: null, userName: null }), t), '—');
    });
});

describe('whenText', () => {
    it('formats a date and leaves what is not a date as it is', () => {
        assert.match(whenText('2026-12-09T10:00:00+00:00', 'en-GB'), /2026/);
        assert.equal(whenText('not a date'), 'not a date');
    });
});
