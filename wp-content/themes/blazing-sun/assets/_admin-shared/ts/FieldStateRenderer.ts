/**
 * FieldStateRenderer — per-field saving/saved/error visual state for
 * debounced-save admin forms (email config, JWT auth, etc.).
 *
 * Single responsibility: field-level visual feedback. Callers pass the
 * set of "active" (currently-dirty) fields and ask for a bulk state
 * transition. No AJAX, no debounce — just DOM class toggles.
 */

export type FieldState = 'saved' | 'error' | null;

const AUTO_RESET_MS = 2000;

export default class FieldStateRenderer {
	private readonly resetTimers = new Map<HTMLElement, ReturnType<typeof setTimeout>>();

	public markSaving(field: HTMLElement | null, activeSet: Set<HTMLElement>): void {
		if (field === null) {
			return;
		}
		const prev = this.resetTimers.get(field);
		if (prev !== undefined) {
			clearTimeout(prev);
			this.resetTimers.delete(field);
		}

		field.classList.remove('bs-field--saved', 'bs-field--error');
		field.classList.add('bs-field--saving');
		activeSet.add(field);
	}

	public applyState(
		state: FieldState,
		fields: Set<HTMLElement>,
		activeSet: Set<HTMLElement>,
	): void {
		for (const field of fields) {
			const prev = this.resetTimers.get(field);
			if (prev !== undefined) {
				clearTimeout(prev);
				this.resetTimers.delete(field);
			}

			field.classList.remove('bs-field--saving', 'bs-field--saved', 'bs-field--error');

			if (state !== null) {
				field.classList.add(`bs-field--${state}`);

				const timer = setTimeout(() => {
					field.classList.remove('bs-field--saved', 'bs-field--error');
					this.resetTimers.delete(field);
				}, AUTO_RESET_MS);
				this.resetTimers.set(field, timer);
			}

			activeSet.delete(field);
		}
	}
}
