import type { LanguageDto, MenuDto, MenuHeader, MenuNode, ScopeDto } from './types';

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

/** The languages in which an item of the tree has a text (the name of a link or of a group, or its address). */
export function usedLanguages(nodes: readonly MenuNode[]): Set<string> {
    const used = new Set<string>();
    const walk = (level: readonly MenuNode[]): void => {
        for (const node of level) {
            [...Object.keys(node.name), ...Object.keys(node.url)].forEach((code) => used.add(code));
            walk(node.children);
        }
    };
    walk(nodes);

    return used;
}

/**
 * The languages the editor offers for a menu that is for `scope`: those of the scope, then the other enabled languages in which an item already
 * has a text (so that none of the texts of the menu becomes unreachable). A scope that is not known is written in every enabled language.
 */
export function editorLanguages(scopes: readonly ScopeDto[], scope: string | null, nodes: readonly MenuNode[], enabled: readonly LanguageDto[]): LanguageDto[] {
    const own = scopes.find((choice) => choice.id === scope)?.languages ?? enabled;
    const used = usedLanguages(nodes);
    const extra = enabled.filter((language) => used.has(language.code) && !own.some((known) => known.code === language.code));

    return [...own, ...extra];
}

/** The names of languages, as a sentence part ("English, French"). */
export function languageNames(languages: readonly LanguageDto[]): string {
    return languages.map((language) => language.name).join(', ');
}

/**
 * The siteaccesses that show a menu of this scope: those of the scope chosen, or every front siteaccess for "every site". A menu that keeps a
 * location of before the scopes has no scope to read them from: none (nothing is said of it).
 */
export function reachOf(scopes: readonly ScopeDto[], header: Pick<MenuHeader, 'scope' | 'rootLocationId'>): string[] {
    if (header.scope === null && header.rootLocationId !== null) {
        return [];
    }

    return scopes.find((choice) => choice.id === header.scope)?.siteaccesses ?? [];
}

/**
 * The items that a siteaccess would not show for want of a name: a link or a group has to have a text in the languages that the siteaccess
 * reads (its own and its fallbacks). A page takes its name from the page, whatever it says here. Gives, by the key of the item, the
 * siteaccesses that miss its name.
 */
export function untranslatedItems(nodes: readonly MenuNode[], siteaccesses: readonly string[], chains: Readonly<Record<string, readonly string[]>>): Map<string, string[]> {
    const found = new Map<string, string[]>();
    const walk = (level: readonly MenuNode[]): void => {
        for (const node of level) {
            if (node.kind !== 'content') {
                const without = siteaccesses.filter((siteaccess) => !(chains[siteaccess] ?? []).some((code) => (node.name[code] ?? '').trim() !== ''));
                if (without.length > 0) {
                    found.set(node.key, without);
                }
            }
            walk(node.children);
        }
    };
    walk(nodes);

    return found;
}
