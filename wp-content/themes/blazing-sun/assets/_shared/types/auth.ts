/**
 * Shared auth types — consumed by frontend/, frontend-auth/ and
 * frontend-profile/ Vite bundles. Kept in a neutral `_shared/types/`
 * tree so each bundle imports via a relative path (no @alias setup
 * required on any build's vite.config).
 */

export type AuthFormKey =
	| 'login'
	| 'register'
	| 'forgot-password'
	| 'activation-code'
	| 'reset-code'
	| 'reset-password';

/**
 * Discriminated response shape every AuthApi call resolves to.
 * Server either returns { success: true, ...data } or { success: false, code, message }.
 */
export type AuthResult<T extends object = Record<string, unknown>> =
	| ({ success: true } & T)
	| { success: false; code: string; message: string };

/** Validation rule contract — a pure predicate over the input value. */
export type ValidationRule = (value: string) => boolean;

export interface ValidationConfig {
	readonly EMAIL_REGEX: RegExp;
	readonly MIN_USERNAME: number;
	readonly MIN_PASSWORD: number;
	readonly PASSWORD_RULES: Readonly<Record<string, ValidationRule>>;
	readonly USERNAME_RULES: Readonly<Record<string, ValidationRule>>;
	readonly CODE_REGEX: RegExp;
}
