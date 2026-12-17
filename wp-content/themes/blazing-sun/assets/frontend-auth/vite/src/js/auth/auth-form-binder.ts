/**
 * AuthFormBinder — binds validation + submit events after HTML injection.
 *
 * Standalone copy for the frontend-auth bundle; mirrors the shape in
 * frontend/vite/src/js/auth/auth-form-binder.ts.
 */

import AuthValidator from './auth-validator.ts';

const MAX_TOGGLES = 10;

export default class AuthFormBinder {
    private readonly validator: AuthValidator;

    constructor() {
        this.validator = new AuthValidator();
    }

    public bind(panel: HTMLElement | null): void {
        if (panel === null) {
            return;
        }

        const form = panel.querySelector<HTMLElement>('.bs-af');
        if (form === null) {
            return;
        }

        const submitBtn = form.querySelector<HTMLButtonElement>('.bs-af-sub-d');

        if (submitBtn !== null) {
            this.validator.bindFields(form, (allValid: boolean) => {
                submitBtn.disabled = !allValid;
                submitBtn.classList.toggle('bs-af-sub-d', !allValid);
            });

            this.bindEnterSubmit(form, submitBtn);
            this.bindAgreeCheckbox(form, submitBtn);
        } else {
            this.validator.bindFields(form, null);
        }

        this.bindPasswordToggles(form);
    }

    public getValidator(): AuthValidator {
        return this.validator;
    }

    private bindEnterSubmit(form: HTMLElement, submitBtn: HTMLButtonElement): void {
        form.addEventListener('keydown', (e) => {
            if (e.key !== 'Enter') {
                return;
            }
            if (e.target instanceof HTMLTextAreaElement) {
                return;
            }
            e.preventDefault();
            if (!submitBtn.disabled) {
                submitBtn.click();
            }
        });
    }

    private bindAgreeCheckbox(form: HTMLElement, submitBtn: HTMLButtonElement): void {
        // GDPR mode has several required boxes (terms and privacy, minimum age).
        for (const agreeCheckbox of Array.from(form.querySelectorAll('[data-bs-validate-agree]')).slice(
            0,
            MAX_TOGGLES
        )) {
            agreeCheckbox.addEventListener('change', () => {
                this.validator.validateAll(form);
                const allValid = this.validator.isFormValid(form);
                submitBtn.disabled = !allValid;
                submitBtn.classList.toggle('bs-af-sub-d', !allValid);
            });
        }
    }

    private bindPasswordToggles(form: HTMLElement): void {
        const toggles = form.querySelectorAll<HTMLElement>('.bs-af-pt');
        const len = Math.min(toggles.length, MAX_TOGGLES);

        for (let i = 0; i < len; i++) {
            const btn = toggles[i];
            if (btn === undefined) {
                continue;
            }
            const wrap = btn.closest<HTMLElement>('.bs-af-pw');
            if (wrap === null) {
                continue;
            }
            const input = wrap.querySelector<HTMLInputElement>('input');
            if (input === null) {
                continue;
            }

            btn.addEventListener('click', () => {
                const isVisible = input.type === 'text';
                input.type = isVisible ? 'password' : 'text';
                btn.classList.toggle('bs-af-pt-a', !isVisible);
            });
        }
    }
}
