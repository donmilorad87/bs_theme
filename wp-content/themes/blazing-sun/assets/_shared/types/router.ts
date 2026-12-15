/**
 * Shared types for the admin hash router.
 *
 * Shared so future bundles (e.g. the customizer) can consume the same
 * Route contract without duplicating interfaces.
 */

/** Parsed URL hash — "#seo/global" → { root: 'seo', sub: 'global' }. */
export interface Route {
	readonly root: string;
	readonly sub: string | null;
}

/** A module that adopts router-driven visibility for a top-level tab. */
export interface RoutePage {
	/** Return the hash segment this page owns (e.g. 'seo', 'general'). */
	readonly id: string;
	/** Called when the router activates this page. */
	activate: (sub: string | null) => void;
	/** Called when another page becomes active (cleanup UI state). */
	deactivate?: () => void;
}

/** Sub-navigation contract — a page that has internal tabs. */
export interface SubNavHost {
	/** Return the list of valid sub-tab ids in render order. */
	readonly subIds: readonly string[];
	/** Set the active sub-tab by id. Called by the router on navigation. */
	showSub: (sub: string) => void;
}
