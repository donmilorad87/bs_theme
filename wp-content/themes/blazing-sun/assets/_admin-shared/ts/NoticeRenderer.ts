/**
 * NoticeRenderer — draws a transient `.bs-admin-notice` banner at the
 * top of the admin wrap. Single responsibility: visual feedback for
 * page-level success/warning/error messages. No AJAX, no state.
 */

export type NoticeType = 'success' | 'warning' | 'error';

const AUTO_DISMISS_MS = 4000;

export default class NoticeRenderer {
	public show(message: string, type: NoticeType): void {
		document.querySelector('.bs-admin-notice')?.remove();

		const notice = document.createElement('div');
		notice.className = `bs-admin-notice bs-admin-notice--${type}`;
		notice.textContent = message;
		document.querySelector('.wrap')?.prepend(notice);

		setTimeout(() => {
			notice.remove();
		}, AUTO_DISMISS_MS);
	}
}
