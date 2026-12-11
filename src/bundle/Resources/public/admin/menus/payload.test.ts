import assert from 'node:assert/strict';
import { test } from 'node:test';

import { addNode, createNode, fromApi, isAllowedUrl, keyAfterSave, moveNode, signature, toPayload, updateNode } from './tree';
import type { ApiItem } from './types';

const items: ApiItem[] = [
    { id: 1, remoteId: 'r1', kind: 'link', name: { 'eng-GB': 'Home', 'fre-FR': 'Accueil' }, url: { 'eng-GB': '/', 'fre-FR': '/fr' }, target: '_blank', active: true, content: null, children: [] },
    { id: 2, remoteId: 'r2', kind: 'container', name: { 'eng-GB': 'Group' }, url: {}, target: null, active: false, content: null, children: [
        { id: 3, remoteId: 'r3', kind: 'content', name: {}, url: {}, target: null, active: true, content: { id: 30, name: 'About', locationId: 300, available: true, hidden: false }, children: [] },
    ] },
];

test('a move and a save keep the name of every language', () => {
    const moved = moveNode(fromApi(items), 'item-1', 'item-2', 1);
    const payload = toPayload(moved, 'v1');
    const group = payload.items[0];
    assert.equal(group.id, 2);
    assert.deepEqual(group.children.map((c) => c.id), [3, 1], 'the order is the position, so the position 0 is written for the first');
    assert.deepEqual(group.children[1].name, { 'eng-GB': 'Home', 'fre-FR': 'Accueil' });
    assert.deepEqual(group.children[1].url, { 'eng-GB': '/', 'fre-FR': '/fr' });
});

test('the payload has the version, an id for a saved item, a key for a new one, and the content only for a content item', () => {
    const nodes = addNode(fromApi(items), createNode('content', 'new-7', { content: { id: 55, name: 'News', locationId: 5, available: true, hidden: false } }), null);
    const payload = toPayload(nodes, 'abc');
    assert.equal(payload.version, 'abc');
    assert.equal('menu' in payload, false);
    const [home, group, news] = payload.items;
    assert.equal(home.id, 1);
    assert.equal('key' in home, false);
    assert.equal(home.target, '_blank');
    assert.equal(group.active, false);
    assert.equal('contentId' in group, false);
    assert.equal(group.children[0].contentId, 30);
    assert.equal(news.key, 'new-7');
    assert.equal('id' in news, false);
    assert.equal(news.contentId, 55);
});

test('a container sends no address, even one left from when it was a link', () => {
    const nodes = updateNode(fromApi(items), 'item-2', { url: { 'eng-GB': '/old' } });
    assert.deepEqual(toPayload(nodes, 'v').items[1].url, {});
});

test('the header of the menu goes with the tree when the editor changed it', () => {
    const header = { name: 'Main', type: 'main', scope: 'site_group', rootLocationId: null };
    assert.deepEqual(toPayload([], 'v', header).menu, { name: 'Main', type: 'main', scope: 'site_group' });
});

test('the signature changes with a move, a text, a new item, and not with the order of the keys', () => {
    const base = signature(fromApi(items));
    assert.equal(signature(fromApi(items)), base);
    assert.notEqual(signature(moveNode(fromApi(items), 'item-1', null, 1)), base);
    assert.notEqual(signature(updateNode(fromApi(items), 'item-1', { name: { 'eng-GB': 'Home', 'fre-FR': 'Accueil !' } })), base);
    assert.notEqual(signature(addNode(fromApi(items), createNode('link', 'new-1'), null)), base);
    assert.notEqual(signature(fromApi(items), { name: 'A', type: null, rootLocationId: null }), base);
});

test('a new item gets its id from the answer of the save', () => {
    assert.equal(keyAfterSave('new-7', { 'new-7': 41 }), 'item-41');
    assert.equal(keyAfterSave('item-3', { 'new-7': 41 }), 'item-3');
    assert.equal(keyAfterSave(null, { 'new-7': 41 }), null);
});

test('the addresses of the server are the addresses of the editor', () => {
    for (const url of ['', ' ', '/', '/a/b?c=1', '#top', 'https://example.org', 'HTTP://x', 'mailto:a@b.c', 'tel:+3312']) {
        assert.equal(isAllowedUrl(url), true, url);
    }
    for (const url of ['javascript:alert(1)', 'data:text/html,x', 'java\tscript:alert(1)', 'ftp://x', 'example.org', '//evil.test x', '//evil.test', '/\\evil.test', '//', 'a b', 'vbscript:x']) {
        assert.equal(isAllowedUrl(url), false, url);
    }
});
