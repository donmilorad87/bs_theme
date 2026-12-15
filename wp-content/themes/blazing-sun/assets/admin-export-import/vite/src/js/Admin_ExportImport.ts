/**
 * Admin_ExportImport — Export + Import page controller.
 *
 * Single responsibility: wire the #bs_export_settings_btn / #bs_import_settings_btn
 * pair to the admin AJAX endpoints, stream the export payload as a JSON
 * download, and auto-reload after a successful import.
 */

import AjaxClient from '@admin-shared/AjaxClient.ts';
import ButtonStateRenderer from '@admin-shared/ButtonStateRenderer.ts';
import NoticeRenderer from '@admin-shared/NoticeRenderer.ts';

interface ImportedTheme {
    readonly theme?: string;
}

export default class Admin_ExportImport {
    private readonly ajax: AjaxClient;
    private readonly buttons = new ButtonStateRenderer();
    private readonly notices = new NoticeRenderer();

    constructor(ajaxUrl: string) {
        this.ajax = new AjaxClient(ajaxUrl, '');
        this.bindExport();
        this.bindImport();
    }

    private bindExport(): void {
        const form = document.querySelector<HTMLFormElement>('#bs_export_settings_form');
        const btn = document.querySelector<HTMLButtonElement>('#bs_export_settings_btn');
        if (form === null || btn === null) {
            return;
        }
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            void this.runExport(form, btn);
        });
    }

    private async runExport(form: HTMLFormElement, btn: HTMLButtonElement): Promise<void> {
        const nonceEl = form.elements.namedItem('bs_admin_export_settings_nonce');
        const nonce = nonceEl instanceof HTMLInputElement ? nonceEl.value : '';

        this.buttons.set(btn, 'loading');

        const client = new AjaxClient(form.action, nonce);
        const result = await client.postUrlEncoded('bs_admin_export_settings', { input: '1' });

        if (result.success) {
            this.downloadJson(result.data);
            this.buttons.set(btn, 'success');
            this.notices.show('Settings exported successfully.', 'success');
        } else {
            this.buttons.set(btn, 'error');
            this.notices.show('Error exporting settings.', 'error');
        }
    }

    private downloadJson(data: unknown): void {
        const json = JSON.stringify(data, null, 2);
        const blob = new Blob([json], { type: 'application/json' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = `blazing-sun-settings-${this.dateStamp()}.json`;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        URL.revokeObjectURL(url);
    }

    private dateStamp(): string {
        const d = new Date();
        const pad = (n: number): string => String(n).padStart(2, '0');
        return `${d.getFullYear().toString()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
    }

    private bindImport(): void {
        const form = document.querySelector<HTMLFormElement>('#bs_import_settings_form');
        const fileInput = document.querySelector<HTMLInputElement>('#bs_import_settings_file');
        const btn = document.querySelector<HTMLButtonElement>('#bs_import_settings_btn');
        if (form === null || fileInput === null || btn === null) {
            return;
        }

        fileInput.addEventListener('change', () => {
            this.updateImportUI(fileInput, btn);
        });
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            this.readAndSubmit(form, fileInput, btn);
        });
    }

    private updateImportUI(fileInput: HTMLInputElement, btn: HTMLButtonElement): void {
        const file = fileInput.files?.[0];
        const infoEl = document.querySelector<HTMLElement>('#bs_import_file_info');
        const nameEl = document.querySelector<HTMLElement>('#bs_import_file_name');

        if (file?.name.endsWith('.json') === true) {
            btn.disabled = false;
            if (infoEl !== null && nameEl !== null) {
                nameEl.textContent = file.name;
                infoEl.style.display = 'block';
            }
        } else {
            btn.disabled = true;
            if (infoEl !== null) {
                infoEl.style.display = 'none';
            }
        }
    }

    private readAndSubmit(form: HTMLFormElement, fileInput: HTMLInputElement, btn: HTMLButtonElement): void {
        const file = fileInput.files?.[0];
        if (file === undefined) {
            return;
        }

        const nonceEl = form.elements.namedItem('bs_admin_import_settings_nonce');
        const nonce = nonceEl instanceof HTMLInputElement ? nonceEl.value : '';
        const reader = new FileReader();
        reader.addEventListener('load', (e) => {
            const content = typeof e.target?.result === 'string' ? e.target.result : '';
            void this.submit(content, nonce, btn, form);
        });
        reader.readAsText(file);
    }

    private async submit(content: string, nonce: string, btn: HTMLButtonElement, form: HTMLFormElement): Promise<void> {
        let parsed: ImportedTheme;
        try {
            parsed = JSON.parse(content) as ImportedTheme;
        } catch {
            this.notices.show('Invalid JSON file.', 'error');
            return;
        }

        if (parsed.theme !== 'blazing-sun') {
            this.notices.show('This file is not a valid Blazing Sun theme export.', 'error');
            return;
        }

        this.buttons.set(btn, 'loading');
        const client = new AjaxClient(form.action, nonce);
        const result = await client.postUrlEncoded('bs_admin_import_settings', { input: content });

        if (result.success) {
            this.buttons.set(btn, 'success');
            this.notices.show('Settings imported successfully. Reloading page...', 'success');
            setTimeout(() => {
                window.location.reload();
            }, 1500);
        } else {
            this.buttons.set(btn, 'error');
            const msg =
                typeof result.data?.message === 'string' && result.data.message !== ''
                    ? result.data.message
                    : 'Error importing settings.';
            this.notices.show(msg, 'error');
        }
    }
}
