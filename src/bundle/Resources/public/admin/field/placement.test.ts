import assert from 'node:assert/strict';
import { test } from 'node:test';

import { initialPlacements, menuHref, placementOf, readMenu, readOptions, serialize, toggleMenu } from './placement';
import type { MenuDto, NodeDto, Placement } from './placement';

const node = (id: number, label: string, children: NodeDto[] = [], kind: NodeDto['kind'] = 'link'): NodeDto => ({ id, label, kind, children });

// 1 Home, 2 About > [ 3 Team (this content) > [ 4 Staff ], 5 Jobs ], 6 Tools > [ 7 Docs ]
const menu: MenuDto = {
    id: 10,
    name: 'Main',
    defaultParents: [2],
    editable: true,
    loaded: true,
    items: [node(1, 'Home'), node(2, 'About', [node(3, 'Team', [node(4, 'Staff')], 'content'), node(5, 'Jobs')], 'content'), node(6, 'Tools', [node(7, 'Docs')], 'container')],
};
const other: MenuDto = { id: 20, name: 'Footer', defaultParents: [], editable: true, loaded: true, items: [node(30, 'Legal'), node(31, 'Contact')] };
const own: Placement = { id: 3, menuId: 10, parentId: 2, position: 0, moved: false };

test('ticking a menu puts the content under the item of its parent page, at the end', () => {
    assert.deepEqual(toggleMenu([], menu, true), [{ id: null, menuId: 10, parentId: 2, position: 2, moved: false }]);
});

test('ticking a menu that has no item for the parent page puts the content at the first level, at the end', () => {
    assert.deepEqual(toggleMenu([], other, true), [{ id: null, menuId: 20, parentId: null, position: 2, moved: false }]);
});

test('ticking a menu twice does not add a second placement, and unticking removes all of that menu', () => {
    const once = toggleMenu([], menu, true);
    assert.equal(toggleMenu(once, menu, true).length, 1);
    assert.deepEqual(toggleMenu([own, { ...own, id: 8, parentId: null }, { id: null, menuId: 20, parentId: null, position: 0, moved: false }], menu, false), [
        { id: null, menuId: 20, parentId: null, position: 0, moved: false },
    ]);
});

test('the options are read from what the page hands over, and anything else is left out', () => {
    const options = readOptions({
        editable: false,
        language: 'fre-FR',
        menus: [{ id: 10, name: 'Main', items: [{ id: 1, label: 'Home', kind: 'content', children: [{ id: 2 }] }, 'x', { label: 'no id' }], defaultParents: [2, 'a'], editable: false }, 'junk', { name: 'no id' }],
        current: [{ id: 3, menuId: 10, parentId: null, position: 1 }, { id: 4, menuId: 99, parentId: 1, position: 0 }, { menuId: 'x' }],
    });

    assert.equal(options.editable, false);
    assert.equal(options.language, 'fre-FR');
    assert.equal(options.menus.length, 1);
    assert.deepEqual(options.menus[0]?.items, [{ id: 1, label: 'Home', kind: 'content', children: [{ id: 2, label: '#2', kind: 'link', children: [] }] }]);
    assert.deepEqual(options.menus[0]?.defaultParents, [2]);
    assert.equal(options.menus[0]?.editable, false, 'a menu the user may not place in is read-only');
    assert.deepEqual(initialPlacements(options), [{ id: 3, menuId: 10, parentId: null, position: 1, moved: false }], 'a placement in a menu that is not offered is not edited');
    assert.deepEqual(readOptions(null), { editable: true, language: '', menus: [], label: '', parentContentIds: [], current: [] });
});

test('the value of the input is the placements as the field stores them, or nothing', () => {
    assert.equal(serialize([]), '');
    assert.deepEqual(JSON.parse(serialize([{ id: 3, menuId: 10, parentId: 2, position: 0, moved: true }, { id: null, menuId: 20, parentId: null, position: 4, moved: false }])), [
        { id: 3, menuId: 10, parentId: 2, position: 0, moved: true },
        { id: null, menuId: 20, parentId: null, position: 4, moved: false },
    ]);
});

test('a menu that came without its items says so, and the one the server gives for it is read the same way', () => {
    const options = readOptions({ parentContentIds: [5, 'x', 7], menus: [{ id: 10, name: 'Main', items: [], defaultParents: [], editable: true, loaded: false }, { id: 20, name: 'Footer', items: [], editable: false }] });

    assert.deepEqual(options.parentContentIds, [5, 7]);
    assert.deepEqual(options.menus.map((menu) => menu.loaded), [false, true], 'a menu without the flag has its items');

    const full = readMenu({ id: 10, name: 'Main', items: [{ id: 1, label: 'Home', kind: 'link', children: [] }], defaultParents: [1], editable: true, loaded: true });
    assert.equal(full?.loaded, true);
    assert.deepEqual(full?.defaultParents, [1]);
    assert.equal(readMenu({ name: 'no id' }), null);
    assert.equal(readMenu('junk'), null);
});

test('the address of a menu is the one of the menu 0 with the id, the language and the parents', () => {
    assert.equal(menuHref('/admin/api/masilia/menus/0/placement', 12, 'eng-GB', [5, 7]), '/admin/api/masilia/menus/12/placement?language=eng-GB&parents=5%2C7');
    assert.equal(menuHref('/api/masilia/menus/0/placement', 3, 'fre-FR', []), '/api/masilia/menus/3/placement?language=fre-FR');
});
