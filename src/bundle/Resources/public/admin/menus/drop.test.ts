import assert from 'node:assert/strict';
import { test } from 'node:test';

import { alreadyIn, contentIdsOf, dragPayload, isDraggable, mergeChildren, pageContent, parseDragPayload } from './contentTree';
import type { ContentTreeNodeDto, DraggedPage } from './contentTree';
import { ROOT_KEY, canDropMove, canDropNew, dropMove, dropPages, dropPlace, fromApi } from './tree';
import type { ApiItem, MenuNode } from './types';

const api = (id: number, kind: ApiItem['kind'], name: string, children: ApiItem[] = []): ApiItem => ({
    id, remoteId: `r${id}`, kind, name: kind === 'content' ? {} : { 'eng-GB': name }, url: {}, target: null, active: true,
    content: kind === 'content' ? { id: id * 10, name, locationId: id * 100, available: true, hidden: false } : null, children,
});

// Home; Group > [About, Docs]; Contact
const tree = (): MenuNode[] => fromApi([
    api(1, 'link', 'Home'),
    api(2, 'container', 'Group', [api(3, 'content', 'About'), api(4, 'link', 'Docs')]),
    api(6, 'link', 'Contact'),
]);

const outline = (nodes: readonly MenuNode[]): string => nodes.map((n) => `${n.name['eng-GB'] ?? `#${n.content?.id}${n.content?.name ? `:${n.content.name}` : ''}`}${n.children.length > 0 ? `(${outline(n.children)})` : ''}`).join(' ');

const page = (contentId: number, name = `Page ${contentId}`): DraggedPage => ({ contentId, locationId: contentId + 1000, name, hidden: false });

const keys = (): (() => string) => {
    let n = 0;

    return () => `new-${++n}`;
};

const dto = (over: Partial<ContentTreeNodeDto> = {}): ContentTreeNodeDto => ({
    locationId: 70, contentId: 570, name: 'About', contentTypeIdentifier: 'page', isContainer: false, eligible: true, hidden: false, inMenu: false, ...over,
});

test('a drop on an item is a drop at the end of its children, a drop between two items has an index, the top of the tree is the first level', () => {
    assert.deepEqual(dropPlace('item-2'), { parentKey: 'item-2', index: null });
    assert.deepEqual(dropPlace('item-2', 1), { parentKey: 'item-2', index: 1 });
    assert.deepEqual(dropPlace(ROOT_KEY, 0), { parentKey: null, index: 0 });
    assert.deepEqual(dropPlace(ROOT_KEY), { parentKey: null, index: null });
    assert.deepEqual(dropPlace('item-2', -3), { parentKey: 'item-2', index: 0 }, 'an index under 0 is 0');
});

test('a page dragged in goes where it was dropped: at the end of an item, between two items, at the top', () => {
    const at = (parentKey: string | null, index: number | null) => outline(dropPages(tree(), [page(9, 'Nine')], { parentKey, index }, keys()).nodes);
    assert.equal(at('item-2', null), 'Home Group(#30:About Docs #9:Nine) Contact');
    assert.equal(at('item-2', 0), 'Home Group(#9:Nine #30:About Docs) Contact');
    assert.equal(at(null, 1), 'Home #9:Nine Group(#30:About Docs) Contact');
    assert.equal(at(null, null), 'Home Group(#30:About Docs) Contact #9:Nine');
    assert.equal(at(null, 99), 'Home Group(#30:About Docs) Contact #9:Nine', 'an index past the end is the end');
});

test('a page dragged into an empty menu becomes its first item', () => {
    const result = dropPages([], [page(9, 'Nine')], dropPlace(ROOT_KEY), keys());
    assert.equal(outline(result.nodes), '#9:Nine');
    assert.deepEqual(result.added, ['new-1']);
    assert.equal(result.nodes[0].kind, 'content');
    assert.equal(result.nodes[0].id, null);
});

test('several pages keep the order they were dragged in, one after the other from the place of the drop', () => {
    const result = dropPages(tree(), [page(7, 'Seven'), page(8, 'Eight')], { parentKey: null, index: 1 }, keys());
    assert.equal(outline(result.nodes), 'Home #7:Seven #8:Eight Group(#30:About Docs) Contact');
    assert.deepEqual(result.added, ['new-1', 'new-2']);
});

test('a page the menu already has is added again: it is shown twice, not refused', () => {
    const result = dropPages(tree(), [page(30, 'About')], { parentKey: null, index: 0 }, keys());
    assert.equal(outline(result.nodes), '#30:About Home Group(#30:About Docs) Contact');
});

test('a drop under an item that is not in the tree adds nothing', () => {
    const before = tree();
    const result = dropPages(before, [page(9)], { parentKey: 'item-999', index: 0 }, keys());
    assert.deepEqual(result.added, []);
    assert.equal(outline(result.nodes), outline(before));
    assert.equal(canDropNew(before, { parentKey: 'item-999', index: null }), false);
    assert.equal(canDropNew(before, { parentKey: 'item-2', index: null }), true);
    assert.equal(canDropNew(before, { parentKey: null, index: null }), true);
});

test('an item of the tree dropped moves, with what is below it, and the index counts without it', () => {
    assert.equal(outline(dropMove(tree(), 'item-6', dropPlace('item-2', 0))), 'Home Group(Contact #30:About Docs)');
    assert.equal(outline(dropMove(tree(), 'item-1', dropPlace(ROOT_KEY, 1))), 'Group(#30:About Docs) Home Contact', 'one place down within the list');
    assert.equal(outline(dropMove(tree(), 'item-4', dropPlace(ROOT_KEY))), 'Home Group(#30:About) Contact Docs');
});

test('an item cannot be dropped into itself or into what is below it', () => {
    const before = tree();
    assert.equal(canDropMove(before, 'item-2', { parentKey: 'item-2', index: null }), false);
    assert.equal(canDropMove(before, 'item-2', { parentKey: 'item-3', index: 0 }), false);
    assert.equal(outline(dropMove(before, 'item-2', { parentKey: 'item-3', index: 0 })), outline(before));
    assert.equal(canDropMove(before, 'item-2', dropPlace(ROOT_KEY, 0)), true);
});

test('only a page of a type that can go in a menu is dragged, and the drag object tells what the menu needs', () => {
    assert.equal(isDraggable(dto()), true);
    assert.equal(isDraggable(dto({ eligible: false, isContainer: true })), false);

    const payload = parseDragPayload(dragPayload([dto(), dto({ locationId: 71, contentId: 571, eligible: false }), dto({ locationId: 72, contentId: 572, hidden: true })]));
    assert.deepEqual(payload.map((p) => [p.contentId, p.locationId, p.hidden]), [[570, 70, false], [572, 72, true]]);
});

test('what is dropped on the tree from anywhere else is not a page and is left out', () => {
    for (const raw of ['', 'not json', '{}', '"x"', '[1,"a",null]', '[{"contentId":"5","locationId":1}]', '[{"contentId":0,"locationId":1}]', '[{"contentId":1.5,"locationId":1}]']) {
        assert.deepEqual(parseDragPayload(raw), [], raw);
    }
    assert.deepEqual(parseDragPayload('[{"contentId":5,"locationId":6}]'), [{ contentId: 5, locationId: 6, name: '', hidden: false }], 'a name and a flag are optional');
});

test('a dragged page becomes the content of the item, as a page chosen with the content browser does', () => {
    assert.deepEqual(pageContent(page(9, 'Nine')), { id: 9, name: 'Nine', locationId: 1009, available: true, hidden: false });
});

test('the pages the menu has now are those of the tree, saved or not, at any depth', () => {
    const added = dropPages(tree(), [page(9)], { parentKey: 'item-2', index: 0 }, keys()).nodes;
    assert.deepEqual([...contentIdsOf(added)].sort((a, b) => a - b), [9, 30]);
    assert.equal(alreadyIn(dto({ contentId: 9 }), contentIdsOf(added), false), true, 'added since the menu was saved');
    assert.equal(alreadyIn(dto({ contentId: 11 }), contentIdsOf(added), false), false);
    assert.equal(alreadyIn(dto({ contentId: 11, inMenu: true }), new Set(), true), true, 'the server says the saved menu has it');
    assert.equal(alreadyIn(dto({ contentId: 11, inMenu: true }), new Set(), false), false, 'taken out in the editor and not saved yet: the tree is the truth');
});

test('the next window of children is added after the ones loaded, without a location twice', () => {
    const merged = mergeChildren([dto({ locationId: 1 }), dto({ locationId: 2 })], [dto({ locationId: 2 }), dto({ locationId: 3 })]);
    assert.deepEqual(merged.map((n) => n.locationId), [1, 2, 3]);
});
