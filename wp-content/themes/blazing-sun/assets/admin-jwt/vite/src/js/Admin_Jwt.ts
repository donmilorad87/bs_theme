/**
 * Admin_Jwt — JWT Auth settings page controller.
 *
 * Debounced auto-save (500 ms) to `bs_admin_save_jwt_auth`. Includes the
 * `#bs_generate_jwt_secret_btn` crypto-random helper. Disables all inputs
 * when user-management is off.
 */

import AjaxClient from '@admin-shared/AjaxClient.ts';
import FieldStateRenderer from '@admin-shared/FieldStateRenderer.ts';
import NoticeRenderer from '@admin-shared/NoticeRenderer.ts';

const MAX_INPUTS = 10;
const DEBOUNCE_MS = 500;

export default class Admin_Jwt {
    private readonly notices = new NoticeRenderer();
    private readonly fieldState = new FieldStateRenderer();
    private readonly activeFields = new Set<HTMLElement>();
    private debounceTimer: ReturnType<typeof setTimeout> | null = null;
    private saving = false;

    constructor() {
        const form = document.querySelector<HTMLFormElement>('#bs_jwt_auth_form');
        if (form === null) {
            return;
        }

        const inputs = form.querySelectorAll<HTMLInputElement | HTMLSelectElement>('.jwtAuthInputs');
        const secret = form.querySelector<HTMLInputElement>('#bs_jwt_secret');
        const expiration = form.querySelector<HTMLInputElement>('#bs_jwt_expiration_hours');
        const generate = form.querySelector<HTMLButtonElement>('#bs_generate_jwt_secret_btn');
        const len = Math.min(inputs.length, MAX_INPUTS);

        for (let i = 0; i < len; i++) {
            const input = inputs[i];
            if (input === undefined) {
                continue;
            }
            const handler = (): void => {
                this.fieldState.markSaving(input.closest<HTMLElement>('.bs-admin-field'), this.activeFields);
                this.debounceSave(form);
            };
            input.addEventListener('input', handler);
            input.addEventListener('change', handler);
        }

        if (generate !== null && secret !== null) {
            generate.addEventListener('click', (e) => {
                e.preventDefault();
                const bytes = new Uint8Array(32);
                crypto.getRandomValues(bytes);
                const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
                secret.value = hex;
                secret.dispatchEvent(new Event('input', { bubbles: true }));
            });
        }

        const canEdit = form.getAttribute('data-user-management-enabled') !== '0';
        if (secret !== null) secret.disabled = !canEdit;
        if (expiration !== null) expiration.disabled = !canEdit;
        if (generate !== null) generate.disabled = !canEdit;
    }

    private debounceSave(form: HTMLFormElement): void {
        if (this.debounceTimer !== null) {
            clearTimeout(this.debounceTimer);
        }
        this.debounceTimer = setTimeout(() => {
            void this.save(form);
        }, DEBOUNCE_MS);
    }

    private async save(form: HTMLFormElement): Promise<void> {
        if (this.saving) {
            return;
        }
        if (form.getAttribute('data-user-management-enabled') === '0') {
            return;
        }
        this.saving = true;
        const fieldsSnapshot = new Set(this.activeFields);
        const nonce = Admin_Jwt.formValue(form, 'bs_admin_save_jwt_auth_nonce');

        const payload = JSON.stringify({
            secret: Admin_Jwt.formValue(form, 'jwt_secret'),
            expiration_hours: parseInt(Admin_Jwt.formValue(form, 'jwt_expiration_hours'), 10) || 24,
        });

        const client = new AjaxClient(ajaxurl, nonce);
        const result = await client.postUrlEncoded('bs_admin_save_jwt_auth', { input: payload });

        if (result.success) {
            this.fieldState.applyState('saved', fieldsSnapshot, this.activeFields);
            this.notices.show('JWT auth settings saved.', 'success');
        } else {
            this.fieldState.applyState('error', fieldsSnapshot, this.activeFields);
            this.notices.show('Error saving JWT auth settings.', 'error');
        }

        this.saving = false;
        if (this.activeFields.size > 0) {
            this.debounceSave(form);
        }
    }

    private static formValue(form: HTMLFormElement, name: string): string {
        const el = form.elements.namedItem(name);
        if (el instanceof HTMLInputElement || el instanceof HTMLTextAreaElement || el instanceof HTMLSelectElement) {
            return el.value;
        }
        return '';
    }
}
