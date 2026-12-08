/** The configuration of the content browser for each use on the page (built by Twig with ibexa_udw_config). */
export interface Udw {
    /** A page for an item */
    content: Record<string, unknown>;
    /** The root of a menu */
    root: Record<string, unknown>;
}
