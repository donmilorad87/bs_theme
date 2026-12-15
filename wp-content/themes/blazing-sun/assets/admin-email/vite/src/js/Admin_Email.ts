/**
 * Admin_Email — Email settings page controller.
 *
 * Debounced auto-save (500 ms after last keystroke) to the
 * `bs_admin_save_email_config` AJAX action. Per-field saving/saved/error
 * visual state via FieldStateRenderer.
 */

import AjaxClient from '@admin-shared/AjaxClient.ts';
import FieldStateRenderer from '@admin-shared/FieldStateRenderer.ts';
import NoticeRenderer from '@admin-shared/NoticeRenderer.ts';

const MAX_INPUTS = 20;
const DEBOUNCE_MS = 500;

export default class Admin_Email {
    private readonly notices = new NoticeRenderer();
    private readonly fieldState = new FieldStateRenderer();
    private readonly activeFields = new Set<HTMLElement>();
    private debounceTimer: ReturnType<typeof setTimeout> | null = null;
    private saving = false;

    constructor() {
        const form = document.querySelector<HTMLFormElement>('#bs_email_config_form');
        if (form === null) {
            return;
        }

        const inputs = form.querySelectorAll<HTMLInputElement | HTMLSelectElement>('.emailConfigInputs');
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
        this.saving = true;
        const fieldsSnapshot = new Set(this.activeFields);
        const nonce = Admin_Email.formValue(form, 'bs_admin_save_email_config_nonce');

        const payload = JSON.stringify({
            host: Admin_Email.formValue(form, 'ec_host'),
            port: parseInt(Admin_Email.formValue(form, 'ec_port'), 10) || 587,
            username: Admin_Email.formValue(form, 'ec_username'),
            password: Admin_Email.formValue(form, 'ec_password'),
            encryption: Admin_Email.formValueOr(form, 'ec_encryption', 'tls'),
            from_email: Admin_Email.formValue(form, 'ec_from_email'),
            from_name: Admin_Email.formValue(form, 'ec_from_name'),
        });

        const client = new AjaxClient(ajaxurl, nonce);
        const result = await client.postUrlEncoded('bs_admin_save_email_config', { input: payload });

        if (result.success) {
            this.fieldState.applyState('saved', fieldsSnapshot, this.activeFields);
            this.notices.show('Email configuration saved.', 'success');
            const pw = form.elements.namedItem('ec_password');
            if (pw instanceof HTMLInputElement) {
                pw.value = '';
            }
        } else {
            this.fieldState.applyState('error', fieldsSnapshot, this.activeFields);
            this.notices.show('Error saving email configuration.', 'error');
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

    private static formValueOr(form: HTMLFormElement, name: string, fallback: string): string {
        const v = Admin_Email.formValue(form, name);
        return v !== '' ? v : fallback;
    }
}
