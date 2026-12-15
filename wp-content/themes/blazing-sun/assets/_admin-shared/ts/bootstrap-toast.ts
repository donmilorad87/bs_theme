/**
 * bootstrap-toast — one-call helper that every per-page admin entry
 * uses to attach the shared Toast instance to `window.bsToast`.
 */

import Toast from './Toast.ts';

export function bootstrapToast(): Toast {
	const toast = new Toast();
	window.bsToast = toast;
	return toast;
}
