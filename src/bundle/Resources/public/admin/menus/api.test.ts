import assert from 'node:assert/strict';
import { test } from 'node:test';

import { fakeFetch } from '@masilia-admin-kit/testing';

import { createApi, editHref, isVersionConflict } from './api';

test('the calls go to the routes of the page with the method of each', async () => {
    const calls = fakeFetch([
        { status: 200, body: { menus: [] } },
        { status: 200, body: { items: [] } },
        { status: 201, body: { menu: { id: 3 } } },
        { status: 200, body: { items: [] } },
        { status: 204, body: null },
    ]);
    const api = createApi(calls.fetcher, 'failed', '/admin/api/masilia/menus');

    await api.list();
    await api.load(4);
    await api.create({ name: 'Main', type: 'main', rootLocationId: 62 });
    await api.save(4, { version: 'v', items: [] });
    await api.remove(4);

    assert.deepEqual(calls.calls.map((c) => [c.init?.method, c.url]), [
        ['GET', '/admin/api/masilia/menus'],
        ['GET', '/admin/api/masilia/menus/4'],
        ['POST', '/admin/api/masilia/menus'],
        ['PUT', '/admin/api/masilia/menus/4'],
        ['DELETE', '/admin/api/masilia/menus/4'],
    ]);
    assert.deepEqual(JSON.parse(String(calls.calls[2].init?.body)), { name: 'Main', type: 'main', rootLocationId: 62 });
});

test('the editor of a menu is the page of the menu 0 with its id', () => {
    assert.equal(editHref('/admin/menus/0', 12), '/admin/menus/12');
    assert.equal(editHref('/admin/menus', 12), '/admin/menus/12');
    assert.equal(editHref('/admin/menus/', 12), '/admin/menus/12');
});

test('a 409 without a problem is a version conflict, one with a problem is a value that is refused', () => {
    assert.equal(isVersionConflict({ ok: false, status: 409, problems: [] }), true);
    assert.equal(isVersionConflict({ ok: false, status: 409, problems: [{ path: 'menu.type' }] }), false);
    assert.equal(isVersionConflict({ ok: false, status: 422, problems: [] }), false);
});
