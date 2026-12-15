/**
 * Admin SEO LLMs.txt sub-tab.
 *
 * Binds the LLMs.txt enable/disable toggle, generate button, and save.
 */

import { ajaxMessage, type AjaxPayload, type AjaxResult } from '@shared-types/admin-ajax.ts';

interface LlmsLoadData extends AjaxPayload {
    readonly llms_enabled?: boolean | number | string;
    readonly llms_content?: string;
}

interface LlmsGenerateData extends AjaxPayload {
    readonly content?: string;
}

export default class Admin_Seo_Llms {
    private readonly nonce: string;
    private readonly ajaxUrl: string;

    constructor(nonce: string, ajaxUrl: string) {
        this.nonce = nonce;
        this.ajaxUrl = ajaxUrl;

        this.bindEvents();
        void this.loadSettings();
    }

    private bindEvents(): void {
        const saveBtn = document.getElementById('bs_seo_llms_save');
        saveBtn?.addEventListener('click', () => {
            void this.save();
        });

        const generateBtn = document.getElementById('bs_seo_llms_generate');
        generateBtn?.addEventListener('click', () => {
            void this.generate();
        });
    }

    private async loadSettings(): Promise<void> {
        const formData = new FormData();
        formData.append('action', 'bs_admin_load_seo_global');
        formData.append('nonce', this.nonce);

        const result = await this.ajaxPostForm<LlmsLoadData>(formData);

        if (!result.success) {
            return;
        }

        const toggle = document.getElementById('bs_seo_llms_enabled');
        if (toggle instanceof HTMLInputElement && result.data.llms_enabled !== undefined) {
            toggle.checked = Boolean(result.data.llms_enabled);
        }

        const contentArea = document.getElementById('bs_seo_llms_content');
        if (contentArea instanceof HTMLTextAreaElement && typeof result.data.llms_content === 'string') {
            contentArea.value = result.data.llms_content;
        }
    }

    private async generate(): Promise<void> {
        const generateBtn = document.getElementById('bs_seo_llms_generate');
        if (generateBtn instanceof HTMLButtonElement) {
            generateBtn.disabled = true;
            generateBtn.textContent = 'Generating...';
        }

        const formData = new FormData();
        formData.append('action', 'bs_admin_generate_llms_txt');
        formData.append('nonce', this.nonce);

        const result = await this.ajaxPostForm<LlmsGenerateData>(formData);

        if (generateBtn instanceof HTMLButtonElement) {
            generateBtn.disabled = false;
            generateBtn.textContent = 'Generate';
        }

        if (result.success) {
            const contentArea = document.getElementById('bs_seo_llms_content');
            if (contentArea instanceof HTMLTextAreaElement && typeof result.data.content === 'string') {
                contentArea.value = result.data.content;
            }

            window.bsToast?.show(ajaxMessage(result, 'LLMs.txt generated.'), 'success');
        } else {
            window.bsToast?.show(ajaxMessage(result, 'Error generating LLMs.txt.'), 'error');
        }
    }

    private async save(): Promise<void> {
        const toggle = document.getElementById('bs_seo_llms_enabled');
        const contentArea = document.getElementById('bs_seo_llms_content');

        const data = {
            llms_enabled: toggle instanceof HTMLInputElement ? toggle.checked : false,
            llms_content: contentArea instanceof HTMLTextAreaElement ? contentArea.value : '',
        };

        const formData = new FormData();
        formData.append('action', 'bs_admin_save_seo_llms');
        formData.append('nonce', this.nonce);
        formData.append('input', JSON.stringify(data));

        const result = await this.ajaxPostForm(formData);

        if (result.success) {
            window.bsToast?.show(ajaxMessage(result, 'LLMs.txt saved.'), 'success');
        } else {
            window.bsToast?.show(ajaxMessage(result, 'Error saving LLMs.txt.'), 'error');
        }
    }

    private async ajaxPostForm<TData extends AjaxPayload = AjaxPayload>(
        formData: FormData
    ): Promise<AjaxResult<TData>> {
        try {
            const response = await fetch(this.ajaxUrl, {
                method: 'POST',
                body: formData,
            });
            return (await response.json()) as AjaxResult<TData>;
        } catch (err) {
            const message = err instanceof Error ? err.message : 'Network error';
            return { success: false, data: { message } };
        }
    }
}
