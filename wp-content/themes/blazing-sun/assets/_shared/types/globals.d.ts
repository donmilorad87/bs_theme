/**
 * Ambient type declarations for browser globals the Blazing Sun
 * admin + frontend bundles attach to `window`. Kept in _shared/ so
 * every Vite build imports one authoritative declaration via its
 * tsconfig `include`.
 *
 * Shapes are declared structurally (not via class imports) so this
 * file has no cross-bundle file dependencies.
 */

export interface CtToast {
	show: (message: string, type: 'success' | 'warning' | 'error') => void;
}

/** Minimal wp.media contract — only the bits the theme's admin bundle uses. */
export interface WpMediaAttachment {
	id?: number;
	url?: string;
	title?: string;
	filename?: string;
	mime?: string;
	alt?: string;
}

export interface WpMediaSelection {
	first: () => { toJSON: () => WpMediaAttachment };
}

export interface WpMediaState {
	get: (key: 'selection') => WpMediaSelection;
}

export interface WpMediaFrame {
	on: (event: 'select', cb: () => void) => void;
	open: () => void;
	state: () => WpMediaState;
}

export interface WpMediaOptions {
	title?: string;
	multiple?: boolean;
	library?: { type?: 'image' | 'audio' | 'video' };
}

export type WpMediaFn = (options: WpMediaOptions) => WpMediaFrame;

/** Minimal wp.customize contract — Customizer API + preview bundle use this. */
export interface WpCustomizeSetting {
	get: () => unknown;
	set: (value: unknown) => void;
	bind: (cb: (value: unknown) => void) => void;
}

export type WpCustomizeFn = ((id: string, cb?: (setting: WpCustomizeSetting) => void) => WpCustomizeSetting) & {
	control?: (id: string, cb?: (control: unknown) => void) => unknown;
	Control?: { extend: (methods: Record<string, unknown>) => unknown };
	preview?: { bind: (event: string, cb: (data: unknown) => void) => void; send: (event: string, data: unknown) => void };
};

export interface WpGlobal {
	media?: WpMediaFn;
	customize?: WpCustomizeFn;
}

export interface TranslationValue {
	readonly singular?: string;
	readonly zero?: string;
	readonly one?: string;
	readonly two?: string;
	readonly few?: string;
	readonly many?: string;
	readonly other?: string;
}

export interface CtTranslationData {
	readonly iso2?: string;
	readonly translations?: Readonly<Record<string, string | TranslationValue>>;
}

export type BsTranslate = (
	key: string,
	args?: Readonly<Record<string, string | number | boolean>>,
	count?: number | string | null,
) => string;

declare global {
	interface Window {
		/** Set by backend/Admin_App bootstrap; used across Admin_* modules. */
		bsToast?: CtToast;
		/** Frontend translation data, injected by wp_localize_script. */
		bsTranslationData?: CtTranslationData;
		/** Exposed by translator.ts for legacy JS consumers. */
		bs_translate?: BsTranslate;
		/** Cookie consent state, set by cookie-consent.ts when GDPR mode is on. */
		bsConsent?: { has: (key: string) => boolean; open: () => void; services: () => string[] };
	}

	/** WordPress injects `wp` as a global on admin pages that enqueue wp-media. */
	const wp: WpGlobal | undefined;

	/** WordPress admin AJAX endpoint URL, defined by wp_localize_script on admin pages. */
	const ajaxurl: string;

	/** wp_localize_script('…', 'wpApiSettings', { nonce, root }) output. */
	const wpApiSettings:
		| {
				readonly nonce: string;
				readonly root?: string;
		  }
		| undefined;
}
