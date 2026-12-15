import assert from 'node:assert/strict';
import { test } from 'node:test';

import { EVERY_SITE, KEEP_ROOT, editorLanguages, headerOf, headerPayload, languageNames, menuScopeLabel, reachOf, scopeOptions, scopeValue, untranslatedItems, usedLanguages, withScope } from './scopes';
import { toPayload } from './tree';
import type { LanguageDto, MenuDto, MenuNode, ScopeDto } from './types';

const t = (key: string, parameters: Record<string, string | number> = {}): string => `${key}${Object.keys(parameters).length === 0 ? '' : `:${Object.values(parameters).join('/')}`}`;

const eng: LanguageDto = { code: 'eng-GB', name: 'English' };
const fre: LanguageDto = { code: 'fre-FR', name: 'French' };
const ara: LanguageDto = { code: 'ara-MA', name: 'Arabic' };

const scopes: ScopeDto[] = [
    { id: null, kind: 'all', site: null, siteaccesses: ['site', 'site_ar'], root: null, languages: [eng, ara], canCreate: true },
    { id: 'site_group', kind: 'site', site: null, siteaccesses: ['site', 'site_ar'], root: { id: 62, name: 'Home' }, languages: [eng, ara], canCreate: true },
    { id: 'site_ar', kind: 'siteaccess', site: 'site_group', siteaccesses: ['site_ar'], root: { id: 62, name: 'Home' }, languages: [ara], canCreate: true },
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

const item = (name: Record<string, string>, children: MenuNode[] = [], url: Record<string, string> = {}): MenuNode => ({ key: 'k', id: 1, remoteId: null, kind: 'link', name, url, target: null, active: true, content: null, children });

test('the languages used are those of every text of the tree, the addresses and the children included', () => {
    const used = usedLanguages([item({ 'eng-GB': 'Home' }, [item({ 'fre-FR': 'Accueil' }, [], { 'spa-ES': '/' })])]);
    assert.deepEqual([...used].sort(), ['eng-GB', 'fre-FR', 'spa-ES']);
});

test('the editor offers the languages of the scope, then the enabled ones in which a text already is, and no other', () => {
    const enabled = [eng, fre, ara];
    const nodes = [item({ 'fre-FR': 'Accueil', 'xxx-XX': 'not enabled' })];

    assert.deepEqual(editorLanguages(scopes, 'site_ar', [], enabled), [ara], 'a menu for the Arabic siteaccess is written in Arabic only');
    assert.deepEqual(editorLanguages(scopes, 'site_ar', nodes, enabled), [ara, fre], 'the French text it already has is not lost; a language nobody enabled is not offered');
    assert.deepEqual(editorLanguages(scopes, 'site_group', nodes, enabled), [eng, ara, fre]);
    assert.deepEqual(editorLanguages(scopes, 'nowhere', [], enabled), enabled, 'a scope that is not known is written in every enabled language');
});

test('the languages are told by their names', () => {
    assert.equal(languageNames([eng, ara]), 'English, Arabic');
});

const chains = { site: ['eng-GB'], site_fr: ['fre-FR'], site_ar: ['ara-MA', 'eng-GB'] };

test('a menu is shown by the siteaccesses of its scope, and a menu that keeps a location says nothing', () => {
    assert.deepEqual(reachOf(scopes, { scope: 'site_ar', rootLocationId: null }), ['site_ar']);
    assert.deepEqual(reachOf(scopes, { scope: 'site_group', rootLocationId: null }), ['site', 'site_ar']);
    assert.deepEqual(reachOf(scopes, { scope: null, rootLocationId: null }), ['site', 'site_ar'], 'every site');
    assert.deepEqual(reachOf(scopes, { scope: null, rootLocationId: 999 }), []);
});

test('a link or a group with no name in the language of a siteaccess is flagged for it, a page never', () => {
    const link = { ...item({ 'eng-GB': 'Home' }), key: 'a' };
    const group = { ...item({ 'fre-FR': 'Groupe' }, [{ ...item({ 'ara-MA': 'x' }), key: 'c' }]), kind: 'container' as const, key: 'b' };
    const page = { ...item({}), kind: 'content' as const, key: 'p' };
    const found = untranslatedItems([link, group, page], ['site', 'site_fr', 'site_ar'], chains);

    assert.deepEqual(found.get('a'), ['site_fr'], 'English is read by site, and by site_ar as its fallback');
    assert.deepEqual(found.get('b'), ['site', 'site_ar'], 'a French name only: the French siteaccess has it');
    assert.deepEqual(found.get('c'), ['site', 'site_fr'], 'an item under a group is looked at too; Arabic is read by site_ar only');
    assert.equal(found.has('p'), false, 'a page takes its name from the page');
});

test('a blank text is no text, and a siteaccess that is not known reads nothing', () => {
    assert.deepEqual(untranslatedItems([{ ...item({ 'eng-GB': '  ' }), key: 'a' }], ['site'], chains).get('a'), ['site']);
    assert.deepEqual(untranslatedItems([{ ...item({ 'eng-GB': 'x' }), key: 'a' }], ['gone'], chains).get('a'), ['gone']);
});
