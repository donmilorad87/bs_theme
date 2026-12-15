/**
 * ButtonStateRenderer — toggles loading/success/error visual state on
 * admin submit buttons, including the auto-reset-after-2s behaviour.
 *
 * Single responsibility: button visual feedback. No AJAX, no form
 * bookkeeping. Shared across every per-page admin bundle.
 */

export type ButtonState = 'loading' | 'success' | 'error' | null;

const AUTO_RESET_MS = 2000;

export default class ButtonStateRenderer {
	private readonly resetTimers = new WeakMap<HTMLElement, ReturnType<typeof setTimeout>>();

	public set(btn: HTMLElement | null, state: ButtonState): void {
		if (btn === null) {
			return;
		}

		const prev = this.resetTimers.get(btn);
		if (prev !== undefined) {
			clearTimeout(prev);
			this.resetTimers.delete(btn);
		}

		btn.dataset.originalText ??= btn.textContent;

		btn.classList.remove('bs-btn--loading', 'bs-btn--success', 'bs-btn--error');

		if (btn instanceof HTMLButtonElement) {
			btn.disabled = state !== null;
		}

		if (state === null) {
			btn.textContent = btn.dataset.originalText;
			return;
		}

		btn.textContent = '';
		btn.classList.add(`bs-btn--${state}`);

		if (state === 'success' || state === 'error') {
			const timer = setTimeout(() => {
				this.set(btn, null);
			}, AUTO_RESET_MS);
			this.resetTimers.set(btn, timer);
		}
	}
}
