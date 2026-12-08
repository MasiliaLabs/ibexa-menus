import assert from 'node:assert/strict';
import { test } from 'node:test';

import { OWN_KEY, ROOT_KEY, canDropGhost, dropOnGhost, ghostTree, idOfKey, itemKey, moveTo, nudge, readOptions } from './placement';
import type { GhostNode, MenuDto, NodeDto, Placement } from './placement';

const node = (id: number, label: string, children: NodeDto[] = [], kind: NodeDto['kind'] = 'link'): NodeDto => ({ id, label, kind, children });

// 1 Home, 2 About > [ 3 Team (this content) > [ 4 Staff ], 5 Jobs ], 6 Tools > [ 7 Docs ]
const menu: MenuDto = {
    id: 10,
    name: 'Main',
    defaultParents: [2],
    items: [node(1, 'Home'), node(2, 'About', [node(3, 'Team', [node(4, 'Staff')], 'content'), node(5, 'Jobs')], 'content'), node(6, 'Tools', [node(7, 'Docs')], 'container')],
};
const saved: Placement = { id: 3, menuId: 10, parentId: 2, position: 0, moved: false };
const fresh: Placement = { id: null, menuId: 10, parentId: 6, position: 1, moved: false };

const outline = (nodes: readonly GhostNode[]): string => nodes.map((n) => `${n.own ? '*' : ''}${n.label}${n.children.length > 0 ? `(${outline(n.children)})` : ''}`).join(' ');

test('the menu tree of the field shows the page where it is, with what is under it', () => {
    assert.equal(outline(ghostTree(menu, saved, 'Team page')), 'Home About(*Team page(Staff) Jobs) Tools(Docs)');
    assert.equal(ghostTree(menu, saved, 'Team page')[1]?.children[0]?.key, OWN_KEY);
});

test('a page that is not in the menu yet is a new node at the place it was given', () => {
    assert.equal(outline(ghostTree(menu, fresh, 'New page')), 'Home About(Team(Staff) Jobs) Tools(Docs *New page)');
    assert.equal(outline(ghostTree(menu, { ...fresh, parentId: null, position: 0 }, 'New page')), '*New page Home About(Team(Staff) Jobs) Tools(Docs)');
    assert.equal(outline(ghostTree(menu, { ...fresh, parentId: null, position: 99 }, 'New page')), 'Home About(Team(Staff) Jobs) Tools(Docs) *New page');
});

test('a placement under an item the menu no longer has goes to the end of the first level', () => {
    assert.equal(outline(ghostTree(menu, { ...fresh, parentId: 999 }, 'New page')), 'Home About(Team(Staff) Jobs) Tools(Docs) *New page');
});

test('the nodes have keys the tree component can use, and the keys give the items back', () => {
    assert.equal(itemKey(5), 'item-5');
    assert.equal(idOfKey('item-5'), 5);
    assert.equal(idOfKey(OWN_KEY), null);
    assert.equal(idOfKey(ROOT_KEY), null);
    assert.equal(idOfKey('item-x'), null);
});

test('the page may be dropped on the top of the tree or on an item, but not on itself or on what is under it', () => {
    assert.equal(canDropGhost(menu, saved, ROOT_KEY), true);
    assert.equal(canDropGhost(menu, saved, itemKey(6)), true);
    assert.equal(canDropGhost(menu, saved, itemKey(3)), false, 'itself');
    assert.equal(canDropGhost(menu, saved, itemKey(4)), false, 'what is under it');
    assert.equal(canDropGhost(menu, saved, itemKey(999)), false, 'an item the menu does not have');
    assert.equal(canDropGhost(menu, fresh, itemKey(3)), true, 'a new page has nothing under it');
});

test('moving the page marks an item that exists as moved and never marks a new one', () => {
    assert.deepEqual(moveTo([saved], menu, 6, 0), [{ id: 3, menuId: 10, parentId: 6, position: 0, moved: true }]);
    assert.deepEqual(moveTo([fresh], menu, null, 0), [{ id: null, menuId: 10, parentId: null, position: 0, moved: false }]);
});

test('the place is counted without the page, kept between 0 and the number of siblings, and null is the end', () => {
    assert.equal(moveTo([saved], menu, 2, 99)[0]?.position, 1, 'About has Jobs once the page left: 1 sibling');
    assert.equal(moveTo([saved], menu, 6, null)[0]?.position, 1);
    assert.equal(moveTo([saved], menu, 6, -4)[0]?.position, 0);
});

test('a move to the place the page already has changes nothing, and a move that is not possible neither', () => {
    assert.deepEqual(moveTo([saved], menu, 2, 0), [saved]);
    assert.deepEqual(moveTo([saved], menu, 4, 0), [saved], 'under what is under the page');
    assert.deepEqual(moveTo([saved], menu, 3, 0), [saved], 'under itself');
    assert.deepEqual(moveTo([], menu, null, 0), []);
});

test('only the placement of the menu that is dropped on changes', () => {
    const footer: Placement = { id: null, menuId: 20, parentId: null, position: 0, moved: false };

    assert.deepEqual(moveTo([saved, footer], menu, 6, 0), [{ ...saved, parentId: 6, position: 0, moved: true }, footer]);
});

test('a drop says the item it lands under and, between two items, the index', () => {
    assert.deepEqual(dropOnGhost([saved], menu, itemKey(6), 1), [{ ...saved, parentId: 6, position: 1, moved: true }]);
    assert.deepEqual(dropOnGhost([saved], menu, itemKey(6)), [{ ...saved, parentId: 6, position: 1, moved: true }], 'on an item: at the end of what it has');
    assert.deepEqual(dropOnGhost([saved], menu, ROOT_KEY, 0), [{ ...saved, parentId: null, position: 0, moved: true }]);
    assert.deepEqual(dropOnGhost([saved], menu, itemKey(4), 0), [saved], 'not under what is under the page');
});

test('the keyboard moves the page one place up or down among its brothers', () => {
    const second: Placement = { ...saved, position: 1 };

    assert.equal(nudge([second], menu, 'up')[0]?.position, 0);
    assert.equal(nudge([saved], menu, 'down')[0]?.position, 1);
    assert.deepEqual(nudge([saved], menu, 'up'), [saved], 'already first');
    assert.deepEqual(nudge([second], menu, 'down'), [second], 'already last');
});

test('the keyboard puts the page under the item above it, or takes it out of its parent, to the place that follows the parent', () => {
    const second: Placement = { ...saved, position: 1 };
    assert.deepEqual(nudge([second], menu, 'indent'), [{ ...saved, parentId: 5, position: 0, moved: true }]);
    assert.deepEqual(nudge([saved], menu, 'indent'), [saved], 'nothing above it');

    // out of About: after About at the first level
    assert.deepEqual(nudge([saved], menu, 'outdent'), [{ ...saved, parentId: null, position: 2, moved: true }]);
    assert.deepEqual(nudge([{ ...saved, parentId: null, position: 0 }], menu, 'outdent'), [{ ...saved, parentId: null, position: 0 }], 'already at the first level');
});

test('the name of the page comes with the options', () => {
    assert.equal(readOptions({ menus: [], current: [], label: 'Team' }).label, 'Team');
    assert.equal(readOptions({ menus: [], current: [] }).label, '');
    assert.equal(readOptions({ menus: [], current: [], label: 7 }).label, '');
});
