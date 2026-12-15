/**
 * Admin SEO settings management.
 *
 * Handles Global, Social, Sitemap, LLMs.txt, and Breadcrumbs sub-tabs
 * within the admin SEO panel.
 */

import { ajaxMessage, type AjaxPayload, type AjaxResult } from '@shared-types/admin-ajax.ts';

import Admin_Seo_Dashboard from './Admin_Seo_Dashboard.ts';
import Admin_Seo_Llms from './Admin_Seo_Llms.ts';
import Admin_Seo_Redirects from './Admin_Seo_Redirects.ts';
import Admin_Seo_Sitemap from './Admin_Seo_Sitemap.ts';

interface SeoGlobalData extends AjaxPayload {
    readonly title_template?: string;
    readonly separator?: string;
    readonly default_description?: string;
    readonly default_keywords?: string;
    readonly kg_type?: string;
    readonly kg_name?: string;
    readonly kg_logo?: string;
    readonly kg_url?: string;
    readonly og_image?: string;
    readonly og_sitename?: string;
    readonly facebook_app_id?: string;
    readonly facebook_admins?: string;
    readonly facebook_page?: string;
    readonly twitter_username?: string;
    readonly twitter_card_type?: string;
    readonly pinterest_verify?: string;
    readonly social_profiles?: string;
    readonly org_legal_name?: string;
    readonly org_founding_date?: string;
    readonly org_slogan?: string;
    readonly org_tax_id?: string;
    readonly org_area_served?: string;
    readonly org_number_of_employees?: string;
    readonly person_job_title?: string;
    readonly person_works_for?: string;
    readonly person_birth_date?: string;
    readonly person_gender?: string;
    readonly person_nationality?: string;
    readonly person_knows_about?: string;
    readonly person_alumni_of?: string;
    readonly breadcrumbs_enabled?: boolean | number | string;
    readonly breadcrumbs_separator?: string;
    readonly breadcrumbs_home_label?: string;
    readonly breadcrumbs_pages?: boolean | number | string;
    readonly breadcrumbs_posts?: boolean | number | string;
}

export default class Admin_Seo {
    private readonly section: HTMLElement | null;
    private readonly nonce: string;
    private readonly ajaxUrl: string;
    private readonly dashboard?: Admin_Seo_Dashboard;
    private readonly redirects?: Admin_Seo_Redirects;
    private readonly sitemapCtrl?: Admin_Seo_Sitemap;
    private readonly llmsCtrl?: Admin_Seo_Llms;

    constructor() {
        this.section = document.querySelector<HTMLElement>('.bs-seo-section');

        if (this.section === null) {
            this.nonce = '';
            this.ajaxUrl = '';
            return;
        }

        this.nonce = this.section.dataset.nonce ?? '';
        this.ajaxUrl = this.section.dataset.ajaxUrl ?? '';

        this.dashboard = new Admin_Seo_Dashboard(this.nonce, this.ajaxUrl);
        this.redirects = new Admin_Seo_Redirects(this.nonce, this.ajaxUrl);
        this.sitemapCtrl = new Admin_Seo_Sitemap(this.nonce, this.ajaxUrl);
        this.llmsCtrl = new Admin_Seo_Llms(this.nonce, this.ajaxUrl);

        this.initGlobal();
        this.initSocial();
        this.initBreadcrumbs();
    }

    /* ═══ A) Global Settings ═══ */

    private initGlobal(): void {
        if (this.section === null) {
            return;
        }

        document.getElementById('bs_seo_global_save')?.addEventListener('click', () => {
            void this.saveGlobal();
        });

        const placeholderBtns = this.section.querySelectorAll<HTMLElement>('.bs-seo-placeholder-btn');
        const maxBtns = 10;
        const len = Math.min(placeholderBtns.length, maxBtns);

        for (let i = 0; i < len; i++) {
            const btn = placeholderBtns[i];
            if (btn === undefined) {
                continue;
            }
            btn.addEventListener('click', () => {
                const input = document.getElementById('bs_seo_title_template');
                if (!(input instanceof HTMLInputElement)) {
                    return;
                }

                const placeholder = btn.dataset.placeholder ?? '';
                const pos = input.selectionStart ?? input.value.length;
                const before = input.value.substring(0, pos);
                const after = input.value.substring(pos);

                input.value = before + placeholder + after;
                input.focus();
                input.setSelectionRange(pos + placeholder.length, pos + placeholder.length);
            });
        }

        document.getElementById('bs_seo_kg_logo_btn')?.addEventListener('click', () => {
            this.openMediaPicker('bs_seo_kg_logo', 'bs_seo_kg_logo_preview', 'bs_seo_kg_logo_remove');
        });

        document.getElementById('bs_seo_kg_logo_remove')?.addEventListener('click', () => {
            this.clearMediaPicker('bs_seo_kg_logo', 'bs_seo_kg_logo_preview', 'bs_seo_kg_logo_remove');
        });

        const kgTypeSelect = document.getElementById('bs_seo_kg_type');
        if (kgTypeSelect instanceof HTMLSelectElement) {
            kgTypeSelect.addEventListener('change', () => {
                this.toggleKgFields(kgTypeSelect.value);
            });
        }

        void this.loadGlobal();
    }

    private toggleKgFields(type: string): void {
        const orgFields = document.getElementById('bs_seo_org_fields');
        const personFields = document.getElementById('bs_seo_person_fields');

        if (orgFields !== null) {
            orgFields.style.display = type === 'Person' ? 'none' : '';
        }
        if (personFields !== null) {
            personFields.style.display = type === 'Person' ? '' : 'none';
        }
    }

    private async loadGlobal(): Promise<void> {
        const result = await this.ajaxPostSimple<SeoGlobalData>('bs_admin_load_seo_global');

        if (!result.success) {
            return;
        }

        const data = result.data;

        this.setInputValue('bs_seo_title_template', data.title_template);
        this.setInputValue('bs_seo_separator', data.separator);
        this.setInputValue('bs_seo_default_description', data.default_description);
        this.setInputValue('bs_seo_default_keywords', data.default_keywords);
        this.setInputValue('bs_seo_kg_name', data.kg_name);
        this.setInputValue('bs_seo_kg_url', data.kg_url);

        const kgTypeSelect = document.getElementById('bs_seo_kg_type');
        if (kgTypeSelect instanceof HTMLSelectElement && data.kg_type !== undefined) {
            kgTypeSelect.value = data.kg_type;
        }

        if (data.kg_logo !== undefined && data.kg_logo !== '') {
            const hidden = document.getElementById('bs_seo_kg_logo');
            if (hidden instanceof HTMLInputElement) {
                hidden.value = data.kg_logo;
            }
            const preview = document.getElementById('bs_seo_kg_logo_preview');
            if (preview instanceof HTMLImageElement) {
                preview.src = data.kg_logo;
                preview.style.display = 'block';
            }
            const removeBtn = document.getElementById('bs_seo_kg_logo_remove');
            if (removeBtn !== null) {
                removeBtn.style.display = 'inline-block';
            }
        }

        this.setInputValue('bs_seo_org_legal_name', data.org_legal_name);
        this.setInputValue('bs_seo_org_founding_date', data.org_founding_date);
        this.setInputValue('bs_seo_org_slogan', data.org_slogan);
        this.setInputValue('bs_seo_org_tax_id', data.org_tax_id);
        this.setInputValue('bs_seo_org_area_served', data.org_area_served);
        this.setInputValue('bs_seo_org_number_of_employees', data.org_number_of_employees);

        this.setInputValue('bs_seo_person_job_title', data.person_job_title);
        this.setInputValue('bs_seo_person_works_for', data.person_works_for);
        this.setInputValue('bs_seo_person_birth_date', data.person_birth_date);
        this.setInputValue('bs_seo_person_nationality', data.person_nationality);
        this.setInputValue('bs_seo_person_knows_about', data.person_knows_about);
        this.setInputValue('bs_seo_person_alumni_of', data.person_alumni_of);

        const genderSelect = document.getElementById('bs_seo_person_gender');
        if (genderSelect instanceof HTMLSelectElement && data.person_gender !== undefined) {
            genderSelect.value = data.person_gender;
        }

        this.toggleKgFields(data.kg_type ?? 'Organization');
    }

    private async saveGlobal(): Promise<void> {
        const data = {
            title_template: this.getInputValue('bs_seo_title_template'),
            separator: this.getInputValue('bs_seo_separator'),
            default_description: this.getInputValue('bs_seo_default_description'),
            default_keywords: this.getInputValue('bs_seo_default_keywords'),
            kg_type: this.getInputValue('bs_seo_kg_type'),
            kg_name: this.getInputValue('bs_seo_kg_name'),
            kg_logo: this.getInputValue('bs_seo_kg_logo'),
            kg_url: this.getInputValue('bs_seo_kg_url'),
            org_legal_name: this.getInputValue('bs_seo_org_legal_name'),
            org_founding_date: this.getInputValue('bs_seo_org_founding_date'),
            org_slogan: this.getInputValue('bs_seo_org_slogan'),
            org_tax_id: this.getInputValue('bs_seo_org_tax_id'),
            org_area_served: this.getInputValue('bs_seo_org_area_served'),
            org_number_of_employees: this.getInputValue('bs_seo_org_number_of_employees'),
            person_job_title: this.getInputValue('bs_seo_person_job_title'),
            person_works_for: this.getInputValue('bs_seo_person_works_for'),
            person_birth_date: this.getInputValue('bs_seo_person_birth_date'),
            person_gender: this.getInputValue('bs_seo_person_gender'),
            person_nationality: this.getInputValue('bs_seo_person_nationality'),
            person_knows_about: this.getInputValue('bs_seo_person_knows_about'),
            person_alumni_of: this.getInputValue('bs_seo_person_alumni_of'),
        };

        const result = await this.ajaxPost('bs_admin_save_seo_global', JSON.stringify(data));

        if (result.success) {
            window.bsToast?.show(ajaxMessage(result, 'Global SEO settings saved.'), 'success');
        } else {
            window.bsToast?.show(ajaxMessage(result, 'Error saving settings.'), 'error');
        }
    }

    /* ═══ B) Social Defaults ═══ */

    private initSocial(): void {
        document.getElementById('bs_seo_social_save')?.addEventListener('click', () => {
            void this.saveSocial();
        });

        document.getElementById('bs_seo_og_image_btn')?.addEventListener('click', () => {
            this.openMediaPicker('bs_seo_og_image', 'bs_seo_og_image_preview', 'bs_seo_og_image_remove');
        });

        document.getElementById('bs_seo_og_image_remove')?.addEventListener('click', () => {
            this.clearMediaPicker('bs_seo_og_image', 'bs_seo_og_image_preview', 'bs_seo_og_image_remove');
        });

        void this.loadSocial();
    }

    private async loadSocial(): Promise<void> {
        const result = await this.ajaxPostSimple<SeoGlobalData>('bs_admin_load_seo_global');

        if (!result.success) {
            return;
        }

        const data = result.data;

        this.setInputValue('bs_seo_og_sitename', data.og_sitename);
        this.setInputValue('bs_seo_facebook_app_id', data.facebook_app_id);
        this.setInputValue('bs_seo_facebook_admins', data.facebook_admins);
        this.setInputValue('bs_seo_facebook_page', data.facebook_page);
        this.setInputValue('bs_seo_twitter_username', data.twitter_username);
        this.setInputValue('bs_seo_pinterest_verify', data.pinterest_verify);
        this.setInputValue('bs_seo_social_profiles', data.social_profiles);

        const cardType = document.getElementById('bs_seo_twitter_card_type');
        if (cardType instanceof HTMLSelectElement && data.twitter_card_type !== undefined) {
            cardType.value = data.twitter_card_type;
        }

        if (data.og_image !== undefined && data.og_image !== '') {
            const hidden = document.getElementById('bs_seo_og_image');
            if (hidden instanceof HTMLInputElement) {
                hidden.value = data.og_image;
            }
            const preview = document.getElementById('bs_seo_og_image_preview');
            if (preview instanceof HTMLImageElement) {
                preview.src = data.og_image;
                preview.style.display = 'block';
            }
            const removeBtn = document.getElementById('bs_seo_og_image_remove');
            if (removeBtn !== null) {
                removeBtn.style.display = 'inline-block';
            }
        }
    }

    private async saveSocial(): Promise<void> {
        const data = {
            og_image: this.getInputValue('bs_seo_og_image'),
            og_sitename: this.getInputValue('bs_seo_og_sitename'),
            facebook_app_id: this.getInputValue('bs_seo_facebook_app_id'),
            facebook_admins: this.getInputValue('bs_seo_facebook_admins'),
            facebook_page: this.getInputValue('bs_seo_facebook_page'),
            twitter_username: this.getInputValue('bs_seo_twitter_username'),
            twitter_card_type: this.getInputValue('bs_seo_twitter_card_type'),
            pinterest_verify: this.getInputValue('bs_seo_pinterest_verify'),
            social_profiles: this.getInputValue('bs_seo_social_profiles'),
        };

        const result = await this.ajaxPost('bs_admin_save_seo_social', JSON.stringify(data));

        if (result.success) {
            window.bsToast?.show(ajaxMessage(result, 'Social settings saved.'), 'success');
        } else {
            window.bsToast?.show(ajaxMessage(result, 'Error saving social settings.'), 'error');
        }
    }

    /* ═══ F) Breadcrumbs ═══ */

    private initBreadcrumbs(): void {
        document.getElementById('bs_seo_breadcrumbs_save')?.addEventListener('click', () => {
            void this.saveBreadcrumbs();
        });

        void this.loadBreadcrumbs();
    }

    private async loadBreadcrumbs(): Promise<void> {
        const result = await this.ajaxPostSimple<SeoGlobalData>('bs_admin_load_seo_global');

        if (!result.success) {
            return;
        }

        const data = result.data;

        const enabledToggle = document.getElementById('bs_seo_breadcrumbs_enabled');
        if (enabledToggle instanceof HTMLInputElement) {
            enabledToggle.checked = Boolean(data.breadcrumbs_enabled);
        }

        this.setInputValue('bs_seo_breadcrumbs_separator', data.breadcrumbs_separator);
        this.setInputValue('bs_seo_breadcrumbs_home_label', data.breadcrumbs_home_label);

        const pagesToggle = document.getElementById('bs_seo_breadcrumbs_pages');
        if (pagesToggle instanceof HTMLInputElement && data.breadcrumbs_pages !== undefined) {
            pagesToggle.checked = Boolean(data.breadcrumbs_pages);
        }

        const postsToggle = document.getElementById('bs_seo_breadcrumbs_posts');
        if (postsToggle instanceof HTMLInputElement && data.breadcrumbs_posts !== undefined) {
            postsToggle.checked = Boolean(data.breadcrumbs_posts);
        }
    }

    private async saveBreadcrumbs(): Promise<void> {
        const enabledToggle = document.getElementById('bs_seo_breadcrumbs_enabled');
        const pagesToggle = document.getElementById('bs_seo_breadcrumbs_pages');
        const postsToggle = document.getElementById('bs_seo_breadcrumbs_posts');

        const data = {
            breadcrumbs_enabled: enabledToggle instanceof HTMLInputElement && enabledToggle.checked,
            breadcrumbs_separator: this.getInputValue('bs_seo_breadcrumbs_separator'),
            breadcrumbs_home_label: this.getInputValue('bs_seo_breadcrumbs_home_label'),
            breadcrumbs_pages: pagesToggle instanceof HTMLInputElement && pagesToggle.checked,
            breadcrumbs_posts: postsToggle instanceof HTMLInputElement && postsToggle.checked,
        };

        const result = await this.ajaxPost('bs_admin_save_seo_breadcrumbs', JSON.stringify(data));

        if (result.success) {
            window.bsToast?.show(ajaxMessage(result, 'Breadcrumb settings saved.'), 'success');
        } else {
            window.bsToast?.show(ajaxMessage(result, 'Error saving breadcrumb settings.'), 'error');
        }
    }

    /* ═══ Media Picker Helpers ═══ */

    private openMediaPicker(hiddenId: string, previewId: string, removeBtnId: string): void {
        if (typeof wp === 'undefined' || wp.media === undefined) {
            return;
        }

        const frame = wp.media({
            title: 'Choose Image',
            multiple: false,
            library: { type: 'image' },
        });

        frame.on('select', () => {
            const attachment = frame.state().get('selection').first().toJSON();
            const url = attachment.url ?? '';

            const hidden = document.getElementById(hiddenId);
            if (hidden instanceof HTMLInputElement) {
                hidden.value = url;
            }

            const preview = document.getElementById(previewId);
            if (preview instanceof HTMLImageElement) {
                preview.src = url;
                preview.style.display = url !== '' ? 'block' : 'none';
            }

            const removeBtn = document.getElementById(removeBtnId);
            if (removeBtn !== null) {
                removeBtn.style.display = url !== '' ? 'inline-block' : 'none';
            }
        });

        frame.open();
    }

    private clearMediaPicker(hiddenId: string, previewId: string, removeBtnId: string): void {
        const hidden = document.getElementById(hiddenId);
        if (hidden instanceof HTMLInputElement) {
            hidden.value = '';
        }

        const preview = document.getElementById(previewId);
        if (preview !== null) {
            preview.style.display = 'none';
        }

        const removeBtn = document.getElementById(removeBtnId);
        if (removeBtn !== null) {
            removeBtn.style.display = 'none';
        }
    }

    /* ═══ Form Value Helpers ═══ */

    private getInputValue(id: string): string {
        const el = document.getElementById(id);
        if (el instanceof HTMLInputElement || el instanceof HTMLTextAreaElement || el instanceof HTMLSelectElement) {
            return el.value;
        }
        return '';
    }

    private setInputValue(id: string, value: string | undefined): void {
        if (value === undefined) {
            return;
        }
        const el = document.getElementById(id);
        if (el instanceof HTMLInputElement || el instanceof HTMLTextAreaElement || el instanceof HTMLSelectElement) {
            el.value = value;
        }
    }

    /* ═══ AJAX Helpers ═══ */

    private async ajaxPost<TData extends AjaxPayload = AjaxPayload>(
        action: string,
        inputJson: string
    ): Promise<AjaxResult<TData>> {
        const formData = new FormData();
        formData.append('action', action);
        formData.append('nonce', this.nonce);
        formData.append('input', inputJson);

        return this.ajaxPostForm<TData>(formData);
    }

    private async ajaxPostSimple<TData extends AjaxPayload = AjaxPayload>(action: string): Promise<AjaxResult<TData>> {
        const formData = new FormData();
        formData.append('action', action);
        formData.append('nonce', this.nonce);

        return this.ajaxPostForm<TData>(formData);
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
