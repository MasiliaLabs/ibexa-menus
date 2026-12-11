import assert from 'node:assert/strict';
import { test } from 'node:test';

import { fakeFetch } from '@masilia-admin-kit/testing';

import { contentSearchHref, createApi, editHref, exportHref, isVersionConflict } from './api';
import { searchTerm } from './contentTree';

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
    await api.create({ name: 'Main', type: 'main', scope: 'site_group', rootLocationId: null });
    await api.save(4, { version: 'v', items: [] });
    await api.remove(4);

    assert.deepEqual(calls.calls.map((c) => [c.init?.method, c.url]), [
        ['GET', '/admin/api/masilia/menus'],
        ['GET', '/admin/api/masilia/menus/4'],
        ['POST', '/admin/api/masilia/menus'],
        ['PUT', '/admin/api/masilia/menus/4'],
        ['DELETE', '/admin/api/masilia/menus/4'],
    ]);
    assert.deepEqual(JSON.parse(String(calls.calls[2].init?.body)), { name: 'Main', type: 'main', scope: 'site_group' });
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

test('the address of the search carries the menu and the text, escaped', () => {
    assert.equal(contentSearchHref('/admin/api/masilia/menus', 3, 'about us & more'), '/admin/api/masilia/menus/content-tree/search?menu_id=3&q=about+us+%26+more');
});

test('a text is searched for from two characters, without the spaces around it', () => {
    assert.equal(searchTerm('a'), null);
    assert.equal(searchTerm('  a '), null);
    assert.equal(searchTerm(' ab '), 'ab');
    assert.equal(searchTerm(''), null);
});

test('the file of a menu is at its own address', () => {
    assert.equal(exportHref('/admin/api/masilia/menus', 7), '/admin/api/masilia/menus/7/export');
});
