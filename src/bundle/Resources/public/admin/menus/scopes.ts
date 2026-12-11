import type { MenuDto, MenuHeader, ScopeDto } from './types';

/** The value of the dropdown for "every site" (a siteaccess or a group is never called `*`). */
export const EVERY_SITE = '*';
/** The value for a menu of before the scopes that no site matches: it keeps its location until a site is chosen. */
export const KEEP_ROOT = '#root';

type Translate = (key: string, parameters?: Record<string, string | number>) => string;

/**
 * What the dropdown offers: every site, then each site followed by its siteaccesses (when it has several). A menu of before the scopes whose
 * location is no site's gets one more entry, so that the page does not pretend it is for every site.
 */
export function scopeOptions(scopes: readonly ScopeDto[], menu: Pick<MenuDto, 'scope' | 'rootLocationId' | 'suggestedScope'> | null, t: Translate): { value: string; label: string }[] {
    // Only the scopes the user may make a menu for, and the one the menu has now (which the user may be unable to choose again).
    const has = (scope: ScopeDto): boolean => menu !== null && scope.id !== null && (scope.id === menu.scope || scope.id === menu.suggestedScope);
    const offered = scopes.filter((scope) => scope.canCreate || has(scope));
    const options = offered.map((scope) => ({ value: scope.id ?? EVERY_SITE, label: scopeLabel(scope, t) }));
    if (menu !== null && menu.scope === null && menu.suggestedScope === null && menu.rootLocationId !== null) {
        options.push({ value: KEEP_ROOT, label: t('scope.keep_root', { root: menu.rootLocationId }) });
    }

    return options;
}

/** How a scope is told to the editor. */
export function scopeLabel(scope: ScopeDto, t: Translate): string {
    if (scope.kind === 'all') {
        return t('scope.all');
    }
    if (scope.kind === 'site') {
        const where = scope.root === null ? '' : ` · ${scope.root.name}`;

        return t('scope.site', { name: scope.id ?? '', siteaccesses: scope.siteaccesses.join(', ') }) + where;
    }

    return t('scope.siteaccess', { name: scope.id ?? '' });
}

/** What the list says a menu is for. */
export function menuScopeLabel(menu: Pick<MenuDto, 'scope' | 'rootLocationId' | 'suggestedScope'>, scopes: readonly ScopeDto[], t: Translate): string {
    if (menu.scope === null && menu.rootLocationId === null) {
        return t('scope.all');
    }
    if (menu.scope === null) {
        return t('scope.legacy', { root: menu.rootLocationId ?? 0 });
    }
    const found = scopes.find((scope) => scope.id === menu.scope);

    return found === undefined ? t('scope.unknown', { name: menu.scope }) : scopeLabel(found, t);
}

/**
 * The header of the editor for a menu as the API gives it. A menu of before the scopes is shown for the one site that has its location
 * (`suggestedScope`), so that saving it gives it that site; with no such site it keeps its location.
 */
export function headerOf(menu: Pick<MenuDto, 'name' | 'type' | 'scope' | 'rootLocationId' | 'suggestedScope'>): MenuHeader {
    if (menu.scope !== null) {
        return { name: menu.name, type: menu.type, scope: menu.scope, rootLocationId: null };
    }
    if (menu.rootLocationId === null) {
        return { name: menu.name, type: menu.type, scope: null, rootLocationId: null };
    }
    if (menu.suggestedScope !== null) {
        return { name: menu.name, type: menu.type, scope: menu.suggestedScope, rootLocationId: null };
    }

    return { name: menu.name, type: menu.type, scope: null, rootLocationId: menu.rootLocationId };
}

/** The value of the dropdown that stands for a header. */
export function scopeValue(header: MenuHeader): string {
    if (header.scope !== null) {
        return header.scope;
    }

    return header.rootLocationId !== null ? KEEP_ROOT : EVERY_SITE;
}

/** The header after a choice in the dropdown: `keptRoot` is the location that `KEEP_ROOT` stands for. */
export function withScope(header: MenuHeader, value: string, keptRoot: number | null): MenuHeader {
    if (value === EVERY_SITE) {
        return { ...header, scope: null, rootLocationId: null };
    }
    if (value === KEEP_ROOT) {
        return { ...header, scope: null, rootLocationId: keptRoot };
    }

    return { ...header, scope: value, rootLocationId: null };
}

/** What a save sends of the header: the scope, or (a menu of before the scopes that keeps its location) the location. */
export function headerPayload(header: MenuHeader): Record<string, unknown> {
    if (header.scope === null && header.rootLocationId !== null) {
        return { name: header.name, type: header.type, rootLocationId: header.rootLocationId };
    }

    return { name: header.name, type: header.type, scope: header.scope };
}
