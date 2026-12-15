/**
 * WordPress admin-ajax.php response envelope used by every Admin_*
 * class in the backend build. Kept in _shared/ so every admin class
 * narrows AJAX payloads against the same contract.
 */

/** Server payload shared by success and error responses. */
export interface AjaxPayload {
	readonly message?: string;
	readonly [key: string]: unknown;
}

/** Discriminated union — `result.success` narrows the payload shape. */
export type AjaxResult<TData extends AjaxPayload = AjaxPayload> =
	| { readonly success: true; readonly data: TData }
	| { readonly success: false; readonly data?: AjaxPayload };

/**
 * Safely read `result.data.message` on either branch of the union.
 * Handy for toast notifications.
 */
export const ajaxMessage = (result: AjaxResult, fallback: string): string => {
	const msg = result.data?.message;
	return typeof msg === 'string' && msg !== '' ? msg : fallback;
};
