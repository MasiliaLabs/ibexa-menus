import assert from 'node:assert/strict';
import { test } from 'node:test';

import { addNode, ancestorKeys, brokenItems, canDrop, count, createNode, descendantCount, displayName, find, fromApi, indent, keyOf, moveBy, moveNode, nodeAtPath, outdent, removeNode, updateNode, validate } from './tree';
import type { ApiItem, MenuNode } from './types';

const api = (id: number, kind: ApiItem['kind'], name: string, children: ApiItem[] = []): ApiItem => ({
    id, remoteId: `r${id}`, kind, name: kind === 'content' ? {} : { 'eng-GB': name }, url: {}, target: null, active: true,
    content: kind === 'content' ? { id: id * 10, name, locationId: id * 100, available: true, hidden: false } : null, children,
});

// Home; Group > [About, Docs > [Guide]]; Contact
const tree = (): MenuNode[] => fromApi([
    api(1, 'link', 'Home'),
    api(2, 'container', 'Group', [api(3, 'content', 'About'), api(4, 'link', 'Docs', [api(5, 'link', 'Guide')])]),
    api(6, 'link', 'Contact'),
]);

/** The tree as text: Name(children) */
const outline = (nodes: readonly MenuNode[]): string => nodes.map((n) => `${n.name['eng-GB'] ?? `#${n.content?.id}`}${n.children.length > 0 ? `(${outline(n.children)})` : ''}`).join(' ');

test('the tree of the API becomes nodes with the key of the saved item', () => {
    const nodes = tree();
    assert.equal(outline(nodes), 'Home Group(#30 Docs(Guide)) Contact');
    assert.equal(nodes[1].key, 'item-2');
    assert.equal(nodes[1].children[0].content?.id, 30);
    assert.equal(count(nodes), 6);
    assert.equal(descendantCount(nodes[1]), 3);
});

test('an item moves to another parent at a place, keeping what is below it', () => {
    const moved = moveNode(tree(), 'item-4', null, 1);
    assert.equal(outline(moved), 'Home Docs(Guide) Group(#30) Contact');
    assert.equal(outline(moveNode(tree(), 'item-6', 'item-2', 0)), 'Home Group(Contact #30 Docs(Guide))');
});

test('the place is counted without the item that moves, so moving down one place within a list lands after the brother', () => {
    assert.equal(outline(moveNode(tree(), 'item-1', null, 1)), 'Group(#30 Docs(Guide)) Home Contact');
    assert.equal(outline(moveBy(tree(), 'item-1', 1)), 'Group(#30 Docs(Guide)) Home Contact');
    assert.equal(outline(moveBy(tree(), 'item-6', -1)), 'Home Contact Group(#30 Docs(Guide))');
});

test('nothing moves into itself or into what is below it', () => {
    const nodes = tree();
    assert.equal(canDrop(nodes, 'item-2', 'item-2'), false);
    assert.equal(canDrop(nodes, 'item-2', 'item-5'), false);
    assert.equal(canDrop(nodes, 'item-5', 'item-2'), true);
    assert.equal(canDrop(nodes, 'item-2', null), true);
    assert.equal(canDrop(nodes, 'nope', null), false);
    assert.equal(canDrop(nodes, 'item-1', 'nope'), false);
    assert.equal(moveNode(nodes, 'item-2', 'item-5', 0), nodes, 'an impossible move gives the same tree');
});

test('the first and the last cannot go further up or down', () => {
    const nodes = tree();
    assert.equal(moveBy(nodes, 'item-1', -1), nodes);
    assert.equal(moveBy(nodes, 'item-6', 1), nodes);
});

test('indent puts an item at the end of the brother above it, outdent after its parent', () => {
    assert.equal(outline(indent(tree(), 'item-6')), 'Home Group(#30 Docs(Guide) Contact)');
    assert.equal(indent(tree(), 'item-1').length, 3, 'the first has no brother above');
    assert.equal(outline(outdent(tree(), 'item-5')), 'Home Group(#30 Docs Guide) Contact');
    const nodes = tree();
    assert.equal(outdent(nodes, 'item-1'), nodes, 'the first level has no parent');
});

test('an item is added under a parent at the end or at a place, and removed with what is below it', () => {
    const added = addNode(tree(), createNode('link', 'new-1', { name: { 'eng-GB': 'New' } }), 'item-4');
    assert.equal(outline(added), 'Home Group(#30 Docs(Guide New)) Contact');
    assert.equal(outline(addNode(tree(), createNode('link', 'new-2', { name: { 'eng-GB': 'Top' } }), null, 0)), 'Top Home Group(#30 Docs(Guide)) Contact');
    assert.equal(outline(addNode(tree(), createNode('link', 'new-3', { name: { 'eng-GB': 'Lost' } }), 'nope')), 'Home Group(#30 Docs(Guide)) Contact Lost', 'an unknown parent is the first level');
    assert.equal(outline(removeNode(tree(), 'item-4')), 'Home Group(#30) Contact');
});

test('an item is updated wherever it is, and the others are left alone', () => {
    const nodes = tree();
    const updated = updateNode(nodes, 'item-5', { name: { 'eng-GB': 'Manual', 'fre-FR': 'Manuel' }, active: false });
    const place = find(updated, 'item-5');
    assert.equal(place?.node.name['fre-FR'], 'Manuel');
    assert.equal(place?.node.active, false);
    assert.equal(updated[0], nodes[0], 'what did not change is the same object');
});

test('the name of an item is its text in the language, or one it has, or the name of its content', () => {
    const nodes = tree();
    assert.equal(displayName(nodes[0], 'eng-GB'), 'Home');
    assert.equal(displayName(nodes[0], 'fre-FR'), 'Home', 'a language without a text shows another');
    assert.equal(displayName(nodes[1].children[0], 'eng-GB'), 'About', 'a content item without a label shows its content');
    assert.equal(displayName(createNode('link', 'new-1'), 'eng-GB'), '');
});

test('a name is required but for a content item, a link address must be allowed, a content item needs its content', () => {
    const nodes: MenuNode[] = [
        createNode('link', 'a', { name: { 'eng-GB': 'Fine' }, url: { 'eng-GB': '/ok' } }),
        createNode('link', 'b', { name: {}, url: { 'eng-GB': 'javascript:alert(1)', 'fre-FR': '/ok' } }),
        createNode('container', 'c', { name: { 'eng-GB': '  ' } }),
        createNode('content', 'd'),
        { ...createNode('container', 'e', { name: { 'eng-GB': 'Group' } }), children: [createNode('link', 'f', { name: { 'eng-GB': 'Child' }, url: { 'eng-GB': 'ftp://x' } })] },
    ];

    assert.deepEqual(validate(nodes), [
        { key: 'b', field: 'name' },
        { key: 'b', field: 'url', language: 'eng-GB' },
        { key: 'c', field: 'name' },
        { key: 'd', field: 'content' },
        { key: 'f', field: 'url', language: 'eng-GB' },
    ]);
    assert.deepEqual(validate([]), []);
});

test('a problem of the server is found by its path', () => {
    const nodes = tree();

    assert.equal(nodeAtPath(nodes, 'items.1.children.1.name.fre-FR')?.node.key, 'item-4');
    assert.equal(nodeAtPath(nodes, 'items.1.children.1.name.fre-FR')?.field, 'name.fre-FR');
    assert.equal(nodeAtPath(nodes, 'items.1.children.1.children.0.url')?.node.key, 'item-5');
    assert.equal(nodeAtPath(nodes, 'items.0.kind')?.field, 'kind');
    assert.equal(nodeAtPath(nodes, 'items.9.name'), null, 'no such item');
    assert.equal(nodeAtPath(nodes, 'menu.name'), null, 'not an item');
});

test('the items whose page is gone or hidden are found wherever they are, in the order of the menu', () => {
    const page = (id: number, available: boolean, hidden: boolean): ApiItem => ({ ...api(id, 'content', ''), content: { id, name: `Page ${id}`, locationId: id, available, hidden } });
    const nodes = fromApi([
        api(1, 'link', 'Home'),
        api(2, 'container', 'Group', [page(3, true, false), page(4, false, false)]),
        page(5, true, true),
    ]);

    assert.deepEqual(brokenItems(nodes).map((node) => node.id), [4, 5]);
    assert.deepEqual(brokenItems(fromApi([api(1, 'link', 'Home')])), []);
});

test('the keys above an item are listed from the first level down', () => {
    const nodes = fromApi([api(1, 'container', 'A', [api(2, 'container', 'B', [api(3, 'link', 'C')])])]);

    assert.deepEqual(ancestorKeys(nodes, keyOf(3)), [keyOf(1), keyOf(2)]);
    assert.deepEqual(ancestorKeys(nodes, keyOf(1)), []);
    assert.deepEqual(ancestorKeys(nodes, 'nope'), []);
});
