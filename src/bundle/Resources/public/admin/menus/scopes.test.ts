import assert from 'node:assert/strict';
import { test } from 'node:test';

import { EVERY_SITE, KEEP_ROOT, headerOf, headerPayload, menuScopeLabel, scopeOptions, scopeValue, withScope } from './scopes';
import { toPayload } from './tree';
import type { MenuDto, ScopeDto } from './types';

const t = (key: string, parameters: Record<string, string | number> = {}): string => `${key}${Object.keys(parameters).length === 0 ? '' : `:${Object.values(parameters).join('/')}`}`;

const scopes: ScopeDto[] = [
    { id: null, kind: 'all', site: null, siteaccesses: ['site', 'site_ar'], root: null, canCreate: true },
    { id: 'site_group', kind: 'site', site: null, siteaccesses: ['site', 'site_ar'], root: { id: 62, name: 'Home' }, canCreate: true },
    { id: 'site_ar', kind: 'siteaccess', site: 'site_group', siteaccesses: ['site_ar'], root: { id: 62, name: 'Home' }, canCreate: true },
];

const menu = (over: Partial<MenuDto>): MenuDto => ({ id: 1, remoteId: 'r', name: 'Main', type: 'main', scope: null, suggestedScope: null, rootLocationId: null, root: null, itemCount: 0, canManage: true, ...over });

test('the dropdown offers every site, each site and each siteaccess, with "every site" as the star', () => {
    assert.deepEqual(scopeOptions(scopes, null, t).map((option) => option.value), [EVERY_SITE, 'site_group', 'site_ar']);
    assert.equal(scopeOptions(scopes, null, t)[1].label, 'scope.site:site_group/site, site_ar · Home');
});

test('a menu of before the scopes that no site has keeps its location and the dropdown says so', () => {
    const lost = menu({ rootLocationId: 999 });
    assert.deepEqual(scopeOptions(scopes, lost, t).at(-1), { value: KEEP_ROOT, label: 'scope.keep_root:999' });
    assert.equal(scopeOptions(scopes, menu({ rootLocationId: 62, suggestedScope: 'site_group' }), t).length, 3, 'a menu with a site to be given needs no such entry');
});

test('a menu of before the scopes is shown for the site that has its location, so that a save gives it that site', () => {
    assert.deepEqual(headerOf(menu({ rootLocationId: 62, suggestedScope: 'site_group' })), { name: 'Main', type: 'main', scope: 'site_group', rootLocationId: null });
    assert.deepEqual(headerOf(menu({ rootLocationId: 999 })), { name: 'Main', type: 'main', scope: null, rootLocationId: 999 });
    assert.deepEqual(headerOf(menu({ scope: 'site_ar', rootLocationId: 62 })), { name: 'Main', type: 'main', scope: 'site_ar', rootLocationId: null });
    assert.equal(scopeValue(headerOf(menu({}))), EVERY_SITE);
});

test('the choice in the dropdown makes the header, and the save sends the scope or the kept location', () => {
    const header = headerOf(menu({ rootLocationId: 999 }));
    assert.equal(scopeValue(header), KEEP_ROOT);
    assert.deepEqual(headerPayload(header), { name: 'Main', type: 'main', rootLocationId: 999 });

    const arabic = withScope(header, 'site_ar', 999);
    assert.deepEqual(headerPayload(arabic), { name: 'Main', type: 'main', scope: 'site_ar' });
    assert.deepEqual(headerPayload(withScope(arabic, EVERY_SITE, 999)), { name: 'Main', type: 'main', scope: null });
    assert.deepEqual(headerPayload(withScope(arabic, KEEP_ROOT, 999)), { name: 'Main', type: 'main', rootLocationId: 999 });
    assert.deepEqual(toPayload([], 'v', arabic).menu, { name: 'Main', type: 'main', scope: 'site_ar' });
});

test('the list says what a menu is for', () => {
    assert.equal(menuScopeLabel(menu({}), scopes, t), 'scope.all');
    assert.equal(menuScopeLabel(menu({ scope: 'site_ar', rootLocationId: 62 }), scopes, t), 'scope.siteaccess:site_ar');
    assert.equal(menuScopeLabel(menu({ rootLocationId: 62 }), scopes, t), 'scope.legacy:62');
    assert.equal(menuScopeLabel(menu({ scope: 'gone' }), scopes, t), 'scope.unknown:gone');
});

test('the dropdown offers only the scopes the user may make a menu for, and keeps the one the menu has', () => {
    const limited = scopes.map((scope) => ({ ...scope, canCreate: scope.id === 'site_ar' }));

    assert.deepEqual(scopeOptions(limited, null, t).map((option) => option.value), ['site_ar']);
    assert.deepEqual(scopeOptions(limited, menu({ scope: 'site_group', rootLocationId: 62 }), t).map((option) => option.value), ['site_group', 'site_ar'], 'a menu of a site the user may see keeps its site in the list');
});
