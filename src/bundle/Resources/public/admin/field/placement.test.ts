import assert from 'node:assert/strict';
import { test } from 'node:test';

import { initialPlacements, placementOf, readOptions, serialize, toggleMenu } from './placement';
import type { MenuDto, NodeDto, Placement } from './placement';

const node = (id: number, label: string, children: NodeDto[] = [], kind: NodeDto['kind'] = 'link'): NodeDto => ({ id, label, kind, children });

// 1 Home, 2 About > [ 3 Team (this content) > [ 4 Staff ], 5 Jobs ], 6 Tools > [ 7 Docs ]
const menu: MenuDto = {
    id: 10,
    name: 'Main',
    defaultParents: [2],
    items: [node(1, 'Home'), node(2, 'About', [node(3, 'Team', [node(4, 'Staff')], 'content'), node(5, 'Jobs')], 'content'), node(6, 'Tools', [node(7, 'Docs')], 'container')],
};
const other: MenuDto = { id: 20, name: 'Footer', defaultParents: [], items: [node(30, 'Legal'), node(31, 'Contact')] };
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
        menus: [{ id: 10, name: 'Main', items: [{ id: 1, label: 'Home', kind: 'content', children: [{ id: 2 }] }, 'x', { label: 'no id' }], defaultParents: [2, 'a'] }, 'junk', { name: 'no id' }],
        current: [{ id: 3, menuId: 10, parentId: null, position: 1 }, { id: 4, menuId: 99, parentId: 1, position: 0 }, { menuId: 'x' }],
    });

    assert.equal(options.editable, false);
    assert.equal(options.language, 'fre-FR');
    assert.equal(options.menus.length, 1);
    assert.deepEqual(options.menus[0]?.items, [{ id: 1, label: 'Home', kind: 'content', children: [{ id: 2, label: '#2', kind: 'link', children: [] }] }]);
    assert.deepEqual(options.menus[0]?.defaultParents, [2]);
    assert.deepEqual(initialPlacements(options), [{ id: 3, menuId: 10, parentId: null, position: 1, moved: false }], 'a placement in a menu that is not offered is not edited');
    assert.deepEqual(readOptions(null), { editable: true, language: '', menus: [], label: '', current: [] });
});

test('the value of the input is the placements as the field stores them, or nothing', () => {
    assert.equal(serialize([]), '');
    assert.deepEqual(JSON.parse(serialize([{ id: 3, menuId: 10, parentId: 2, position: 0, moved: true }, { id: null, menuId: 20, parentId: null, position: 4, moved: false }])), [
        { id: 3, menuId: 10, parentId: 2, position: 0, moved: true },
        { id: null, menuId: 20, parentId: null, position: 4, moved: false },
    ]);
});
