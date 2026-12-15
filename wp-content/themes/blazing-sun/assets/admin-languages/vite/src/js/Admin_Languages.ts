/**
 * Admin Languages management.
 *
 * Handles language CRUD, translation editor, and page translation
 * within the admin Languages accordion tab.
 */

import { ajaxMessage, type AjaxPayload, type AjaxResult } from '@shared-types/admin-ajax.ts';

interface LanguageRow {
    readonly iso2: string;
    readonly iso3?: string;
    readonly native_name?: string;
    readonly locales?: readonly string[];
    readonly flag?: string;
    readonly is_default?: boolean;
    readonly enabled?: boolean;
}

interface LanguageUpdatePayload {
    readonly iso2: string;
    readonly native_name?: string;
    readonly iso3?: string;
    readonly locale?: string;
    readonly flag?: string;
}

interface AddLanguageData extends AjaxPayload {
    readonly language?: LanguageRow;
    readonly type?: 'success' | 'warning' | 'error';
}

interface TranslationData extends AjaxPayload {
    readonly keys?: readonly string[];
    readonly translations?: Readonly<Record<string, Record<string, string | TranslationValueObject>>>;
    readonly languages?: readonly { readonly iso2: string; readonly native_name: string }[];
}

interface TranslationValueObject {
    readonly singular?: string;
    readonly zero?: string;
    readonly one?: string;
    readonly two?: string;
    readonly few?: string;
    readonly many?: string;
    readonly other?: string;
}

interface PageTranslation {
    readonly id: number;
    readonly title: string;
    readonly slug?: string;
    readonly parent_id?: number;
    readonly status: string;
    readonly edit_url?: string;
}

interface PageTranslationsData extends AjaxPayload {
    readonly pages?: readonly PageTranslation[];
}

interface PageSaveData extends AjaxPayload {
    readonly title?: string;
    readonly slug?: string;
    readonly parent_id?: number;
}

type PluralForm = 'zero' | 'one' | 'two' | 'few' | 'many' | 'other';
const PLURAL_FORMS: readonly PluralForm[] = ['zero', 'one', 'two', 'few', 'many', 'other'];

export default class Admin_Languages {
    private readonly section: HTMLElement | null;
    private readonly nonce: string;
    private readonly ajaxUrl: string;
    private currentTransKey = '';
    private allKeys: readonly string[] = [];
    private debounceTimer: ReturnType<typeof setTimeout> | null = null;
    private currentKeyIsPlural = false;

    constructor() {
        this.section = document.querySelector<HTMLElement>('.bs-lang-section');

        if (this.section === null) {
            this.nonce = '';
            this.ajaxUrl = '';
            return;
        }

        this.nonce = this.section.dataset.nonce ?? '';
        this.ajaxUrl = this.section.dataset.ajaxUrl ?? '';

        this.initLanguages();
        this.initTranslationEditor();
        this.initPageTranslations();
    }

    /* ═══ A) Language Management ═══ */

    private initLanguages(): void {
        const form = document.getElementById('bs_add_language_form');
        if (form instanceof HTMLFormElement) {
            form.addEventListener('submit', (e) => {
                void this.handleAddLanguage(e);
            });
            this.bindLangFormValidation();
        }

        document.getElementById('bs_lang_flag_btn')?.addEventListener('click', () => {
            this.openMediaPicker('bs_lang_flag', 'bs_lang_flag_preview', 'bs_lang_flag_remove');
        });
        document.getElementById('bs_lang_flag_remove')?.addEventListener('click', () => {
            this.clearFlag();
        });

        const editForm = document.getElementById('bs_edit_language_form');
        if (editForm instanceof HTMLFormElement) {
            editForm.addEventListener('submit', (e) => {
                void this.handleUpdateLanguage(e);
            });
        }

        document.getElementById('bs_edit_cancel')?.addEventListener('click', () => {
            this.closeEditModal();
        });
        document.querySelector('.bs-lang-edit-modal__backdrop')?.addEventListener('click', () => {
            this.closeEditModal();
        });
        document.getElementById('bs_edit_flag_btn')?.addEventListener('click', () => {
            this.openMediaPicker('bs_edit_flag', 'bs_edit_flag_preview', 'bs_edit_flag_remove');
        });
        document.getElementById('bs_edit_flag_remove')?.addEventListener('click', () => {
            this.clearEditFlag();
        });

        this.bindTableActions();
    }

    private bindTableActions(): void {
        const table = document.getElementById('bs_language_table');
        if (table === null) {
            return;
        }

        table.addEventListener('click', (e) => {
            if (!(e.target instanceof HTMLElement)) {
                return;
            }
            const row = e.target.closest<HTMLElement>('tr[data-iso2]');
            if (row === null) {
                return;
            }
            const iso2 = row.dataset.iso2 ?? '';

            if (e.target.classList.contains('bs-lang-edit')) {
                this.openEditModal(e.target);
            } else if (e.target.classList.contains('bs-lang-set-default')) {
                void this.setDefaultLanguage(iso2);
            } else if (e.target.classList.contains('bs-lang-remove')) {
                this.removeLanguage(iso2);
            }
        });

        table.addEventListener('change', (e) => {
            if (!(e.target instanceof HTMLInputElement) || !e.target.classList.contains('bs-lang-enable-toggle')) {
                return;
            }
            const row = e.target.closest<HTMLElement>('tr[data-iso2]');
            const iso2 = row?.dataset.iso2 ?? '';
            if (iso2 !== '') {
                void this.toggleLanguageEnabled(iso2, e.target.checked);
            }
        });
    }

    private bindLangFormValidation(): void {
        const ids = ['bs_lang_iso2', 'bs_lang_iso3', 'bs_lang_native_name', 'bs_lang_locale'];
        for (const id of ids) {
            document.getElementById(id)?.addEventListener('input', () => {
                this.validateLangForm();
            });
        }
    }

    private validateLangForm(): boolean {
        const iso2 = this.trimmedInputValue('bs_lang_iso2');
        const iso3 = this.trimmedInputValue('bs_lang_iso3');
        const name = this.trimmedInputValue('bs_lang_native_name');
        const locale = this.trimmedInputValue('bs_lang_locale');

        let valid = true;

        valid =
            this.applyValidation('bs_lang_iso2', 'bs_lang_iso2_error', iso2, /^[a-z]{2}$/, {
                missing: 'ISO code is required.',
                pattern: 'Must be exactly 2 lowercase letters.',
            }) && valid;

        valid =
            this.applyOptionalValidation('bs_lang_iso3', 'bs_lang_iso3_error', iso3, /^[a-z]{3}$/, {
                pattern: 'Must be exactly 3 lowercase letters.',
            }) && valid;

        valid =
            this.applyValidation('bs_lang_native_name', 'bs_lang_native_name_error', name, null, {
                missing: 'Native name is required.',
                pattern: '',
            }) && valid;

        valid =
            this.applyOptionalValidation('bs_lang_locale', 'bs_lang_locale_error', locale, /^[a-z]{2}_[A-Z]{2}$/, {
                pattern: 'Must match format: xx_XX (e.g. fr_FR).',
            }) && valid;

        const submitBtn = document.getElementById('bs_lang_submit_btn');
        if (submitBtn instanceof HTMLButtonElement) {
            submitBtn.disabled = !valid;
        }

        return valid;
    }

    private applyValidation(
        inputId: string,
        errorId: string,
        value: string,
        regex: RegExp | null,
        messages: { missing: string; pattern: string }
    ): boolean {
        const field = document.getElementById(inputId)?.closest<HTMLElement>('.bs-lang-add-form__field');
        const error = document.getElementById(errorId);

        if (value === '') {
            field?.classList.add('bs-field--invalid');
            if (error !== null) {
                error.textContent = messages.missing;
            }
            return false;
        }
        if (regex !== null && !regex.test(value)) {
            field?.classList.add('bs-field--invalid');
            if (error !== null) {
                error.textContent = messages.pattern;
            }
            return false;
        }
        field?.classList.remove('bs-field--invalid');
        if (error !== null) {
            error.textContent = '';
        }
        return true;
    }

    private applyOptionalValidation(
        inputId: string,
        errorId: string,
        value: string,
        regex: RegExp,
        messages: { pattern: string }
    ): boolean {
        const field = document.getElementById(inputId)?.closest<HTMLElement>('.bs-lang-add-form__field');
        const error = document.getElementById(errorId);

        if (value !== '' && !regex.test(value)) {
            field?.classList.add('bs-field--invalid');
            if (error !== null) {
                error.textContent = messages.pattern;
            }
            return false;
        }
        field?.classList.remove('bs-field--invalid');
        if (error !== null) {
            error.textContent = '';
        }
        return true;
    }

    private trimmedInputValue(id: string): string {
        const el = document.getElementById(id);
        return el instanceof HTMLInputElement ? el.value.trim() : '';
    }

    private async handleAddLanguage(e: SubmitEvent): Promise<void> {
        e.preventDefault();

        if (!this.validateLangForm()) {
            return;
        }

        const iso2 = this.trimmedInputValue('bs_lang_iso2').toLowerCase();
        const iso3 = this.trimmedInputValue('bs_lang_iso3').toLowerCase();
        const nativeName = this.trimmedInputValue('bs_lang_native_name');
        const locale = this.trimmedInputValue('bs_lang_locale');
        const flag = this.trimmedInputValue('bs_lang_flag');

        const data = { iso2, iso3, native_name: nativeName, locale, flag };
        const result = await this.ajaxPost<AddLanguageData>('bs_admin_add_language', JSON.stringify(data));

        if (result.success) {
            window.bsToast?.show(ajaxMessage(result, 'Language added.'), 'success');
            const form = document.getElementById('bs_add_language_form');
            if (form instanceof HTMLFormElement) {
                form.reset();
            }
            this.clearFlag();

            const submitBtn = document.getElementById('bs_lang_submit_btn');
            if (submitBtn instanceof HTMLButtonElement) {
                submitBtn.disabled = true;
            }

            const fields = document.querySelectorAll('#bs_add_language_form .bs-field--invalid');
            for (const f of fields) {
                f.classList.remove('bs-field--invalid');
            }

            if (result.data.language !== undefined) {
                this.appendLanguageRow(result.data.language);
            }
        } else {
            const type = result.data?.type ?? 'error';
            window.bsToast?.show(
                ajaxMessage(result, 'Error adding language.'),
                type === 'success' || type === 'warning' ? type : 'error'
            );
        }
    }

    private async setDefaultLanguage(iso2: string): Promise<void> {
        const formData = new FormData();
        formData.append('action', 'bs_admin_set_default_language');
        formData.append('nonce', this.nonce);
        formData.append('iso2', iso2);

        const result = await this.ajaxPostForm<AddLanguageData>(formData);

        if (result.success) {
            window.bsToast?.show(ajaxMessage(result, 'Default language updated.'), 'success');
            this.updateDefaultInTable(iso2);
        } else {
            const type = result.data?.type ?? 'error';
            window.bsToast?.show(
                ajaxMessage(result, 'Failed to set default language.'),
                type === 'warning' ? type : 'error'
            );
        }
    }

    private removeLanguage(iso2: string): void {
        this.showConfirmModal(
            'Remove Language',
            `Are you sure you want to remove the language <strong>${this.escapeHtml(iso2.toUpperCase())}</strong>?`,
            'Remove',
            () => {
                this.showRemovePagesModal(iso2);
            }
        );
    }

    private showRemovePagesModal(iso2: string): void {
        const checkboxLabel = (id: string, label: string): string =>
            `<label class="bs-confirm-modal__checkbox-label">` +
            `<input type="checkbox" id="${id}" class="bs-confirm-modal__checkbox" checked>` +
            `<span>${label}</span></label>`;

        const body =
            `<p>The language <strong>${this.escapeHtml(iso2.toUpperCase())}</strong>, its pages, menus and widgets will be removed.</p>` +
            checkboxLabel('bs_remove_force_delete', 'Delete pages permanently (skip trash)') +
            checkboxLabel('bs_remove_posts', 'Remove posts') +
            checkboxLabel('bs_remove_tags', 'Remove tags') +
            checkboxLabel('bs_remove_categories', 'Remove categories') +
            checkboxLabel('bs_remove_menus', 'Remove menus') +
            checkboxLabel('bs_remove_widgets', 'Remove widgets');

        this.showConfirmModal('Remove Language', body, 'Remove Language', () => {
            const checked = (id: string): boolean => {
                const el = document.getElementById(id);
                return el instanceof HTMLInputElement && el.checked;
            };
            void this.executeRemoveLanguage(iso2, {
                forceDelete: checked('bs_remove_force_delete'),
                removePosts: checked('bs_remove_posts'),
                removeTags: checked('bs_remove_tags'),
                removeCategories: checked('bs_remove_categories'),
                removeMenus: checked('bs_remove_menus'),
                removeWidgets: checked('bs_remove_widgets'),
            });
        });
    }

    private async executeRemoveLanguage(
        iso2: string,
        opts: {
            forceDelete: boolean;
            removePosts: boolean;
            removeTags: boolean;
            removeCategories: boolean;
            removeMenus: boolean;
            removeWidgets: boolean;
        }
    ): Promise<void> {
        const formData = new FormData();
        formData.append('action', 'bs_admin_remove_language');
        formData.append('nonce', this.nonce);
        formData.append('iso2', iso2);
        formData.append('force_delete', opts.forceDelete ? 'true' : 'false');
        formData.append('remove_menus', opts.removeMenus ? 'true' : 'false');
        formData.append('remove_widgets', opts.removeWidgets ? 'true' : 'false');
        formData.append('remove_posts', opts.removePosts ? 'true' : 'false');
        formData.append('remove_tags', opts.removeTags ? 'true' : 'false');
        formData.append('remove_categories', opts.removeCategories ? 'true' : 'false');

        const result = await this.ajaxPostForm<AddLanguageData>(formData);

        if (result.success) {
            window.bsToast?.show(ajaxMessage(result, 'Language removed.'), 'success');
            this.removeLanguageRow(iso2);
        } else {
            const type = result.data?.type ?? 'error';
            window.bsToast?.show(
                ajaxMessage(result, 'Failed to remove language.'),
                type === 'warning' ? type : 'error'
            );
        }
    }

    private showConfirmModal(title: string, bodyHtml: string, confirmLabel: string, onConfirm: () => void): void {
        this.closeConfirmModal();

        const backdrop = document.createElement('div');
        backdrop.className = 'bs-confirm-modal__backdrop';

        const panel = document.createElement('div');
        panel.className = 'bs-confirm-modal__panel';

        const heading = document.createElement('h3');
        heading.className = 'bs-confirm-modal__title';
        heading.textContent = title;

        const body = document.createElement('div');
        body.className = 'bs-confirm-modal__body';
        body.innerHTML = bodyHtml;

        const actions = document.createElement('div');
        actions.className = 'bs-confirm-modal__actions';

        const cancelBtn = document.createElement('button');
        cancelBtn.type = 'button';
        cancelBtn.className = 'button bs-confirm-modal__cancel';
        cancelBtn.textContent = 'Cancel';

        const confirmBtn = document.createElement('button');
        confirmBtn.type = 'button';
        confirmBtn.className = 'button button-primary bs-confirm-modal__confirm';
        confirmBtn.textContent = confirmLabel;

        actions.appendChild(cancelBtn);
        actions.appendChild(confirmBtn);

        panel.appendChild(heading);
        panel.appendChild(body);
        panel.appendChild(actions);

        const modal = document.createElement('div');
        modal.className = 'bs-confirm-modal';
        modal.id = 'bs_confirm_modal';
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
        modal.appendChild(backdrop);
        modal.appendChild(panel);

        const close = (): void => {
            modal.remove();
        };
        cancelBtn.addEventListener('click', close);
        backdrop.addEventListener('click', close);
        confirmBtn.addEventListener('click', () => {
            onConfirm();
            close();
        });

        document.body.appendChild(modal);
        confirmBtn.focus();
    }

    private closeConfirmModal(): void {
        document.getElementById('bs_confirm_modal')?.remove();
    }

    private async toggleLanguageEnabled(iso2: string, enabled: boolean): Promise<void> {
        const result = await this.ajaxPost(
            'bs_admin_save_languages',
            JSON.stringify(this.getUpdatedLanguagesArray(iso2, enabled))
        );

        if (!result.success) {
            window.location.reload();
        }
    }

    private getUpdatedLanguagesArray(iso2: string, value: boolean): readonly LanguageRow[] {
        const rows = document.querySelectorAll<HTMLElement>('#bs_language_table tbody tr[data-iso2]');
        const langs: LanguageRow[] = [];
        const max = 50;
        const len = Math.min(rows.length, max);

        for (let i = 0; i < len; i++) {
            const row = rows[i];
            if (row === undefined) {
                continue;
            }
            const currentIso = row.dataset.iso2 ?? '';
            const cells = row.querySelectorAll('td');
            const nameCell = cells[2];
            const toggle = row.querySelector<HTMLInputElement>('.bs-lang-enable-toggle:checked');
            const nameText = nameCell?.textContent ?? '';
            langs.push({
                iso2: currentIso,
                native_name: nameText.trim(),
                enabled: currentIso === iso2 ? value : toggle !== null,
            });
        }

        return langs;
    }

    private openMediaPicker(hiddenId: string, previewId: string, removeBtnId: string): void {
        if (typeof wp === 'undefined' || wp.media === undefined) {
            return;
        }

        const frame = wp.media({
            title: 'Choose Flag',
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

    private clearFlag(): void {
        this.clearMediaPickerUi('bs_lang_flag', 'bs_lang_flag_preview', 'bs_lang_flag_remove');
    }

    private clearEditFlag(): void {
        this.clearMediaPickerUi('bs_edit_flag', 'bs_edit_flag_preview', 'bs_edit_flag_remove');
    }

    private clearMediaPickerUi(hiddenId: string, previewId: string, removeBtnId: string): void {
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

    /* ═══ Table DOM Helpers ═══ */

    private appendLanguageRow(lang: LanguageRow): void {
        const tbody = document.querySelector<HTMLTableSectionElement>('#bs_language_table tbody');
        tbody?.appendChild(this.buildLanguageRow(lang));
    }

    private removeLanguageRow(iso2: string): void {
        document.querySelector(`#bs_language_table tbody tr[data-iso2="${iso2}"]`)?.remove();
    }

    private updateDefaultInTable(newDefaultIso2: string): void {
        const rows = document.querySelectorAll<HTMLElement>('#bs_language_table tbody tr[data-iso2]');
        const max = 50;
        const len = Math.min(rows.length, max);

        for (let i = 0; i < len; i++) {
            const row = rows[i];
            if (row === undefined) {
                continue;
            }
            const iso2 = row.dataset.iso2 ?? '';
            const cells = row.querySelectorAll<HTMLElement>('td');
            const defaultTd = cells[4];
            const enabledTd = cells[5];
            const actionsTd = cells[6];
            if (defaultTd === undefined || enabledTd === undefined || actionsTd === undefined) {
                continue;
            }

            if (iso2 === newDefaultIso2) {
                defaultTd.innerHTML = '<span class="bs-lang-table__badge bs-lang-table__badge--default">Default</span>';
                const toggle = enabledTd.querySelector<HTMLInputElement>('.bs-lang-enable-toggle');
                if (toggle !== null) {
                    toggle.checked = true;
                    toggle.disabled = true;
                }
                actionsTd.querySelector('.bs-lang-remove')?.remove();
            } else {
                if (defaultTd.querySelector('.bs-lang-table__badge--default') !== null) {
                    defaultTd.innerHTML =
                        '<button type="button" class="button button-small bs-lang-set-default">Set Default</button>';
                }
                const toggle = enabledTd.querySelector<HTMLInputElement>('.bs-lang-enable-toggle');
                if (toggle !== null) {
                    toggle.disabled = false;
                }
                if (
                    actionsTd.querySelector('.bs-lang-edit') !== null &&
                    actionsTd.querySelector('.bs-lang-remove') === null
                ) {
                    const removeBtn = document.createElement('button');
                    removeBtn.type = 'button';
                    removeBtn.className = 'button button-small bs-lang-remove';
                    removeBtn.title = 'Remove';
                    removeBtn.textContent = '\u00D7';
                    actionsTd.appendChild(removeBtn);
                }
            }
        }
    }

    private updateLanguageRow(iso2: string, data: LanguageUpdatePayload): void {
        const row = document.querySelector<HTMLElement>(`#bs_language_table tbody tr[data-iso2="${iso2}"]`);
        if (row === null) {
            return;
        }

        const cells = row.querySelectorAll<HTMLElement>('td');

        if (cells[0] !== undefined && data.flag !== undefined) {
            if (data.flag !== '') {
                cells[0].innerHTML = `<img src="${this.escapeAttr(data.flag)}" alt="" class="bs-lang-table__flag">`;
            } else {
                cells[0].innerHTML = `<span class="bs-lang-table__flag-placeholder">${this.escapeHtml(iso2.toUpperCase())}</span>`;
            }
        }

        if (cells[2] !== undefined && data.native_name !== undefined && data.native_name !== '') {
            cells[2].textContent = data.native_name;
        }

        if (cells[3] !== undefined && data.locale !== undefined) {
            cells[3].textContent = data.locale;
        }

        const editBtn = row.querySelector<HTMLElement>('.bs-lang-edit');
        if (editBtn !== null) {
            editBtn.dataset.iso2 = iso2;
            editBtn.dataset.iso3 = data.iso3 ?? '';
            editBtn.dataset.nativeName = data.native_name ?? '';
            editBtn.dataset.locale = data.locale ?? '';
            editBtn.dataset.flag = data.flag ?? '';
        }
    }

    private buildLanguageRow(lang: LanguageRow): HTMLTableRowElement {
        const row = document.createElement('tr');
        row.dataset.iso2 = lang.iso2;

        const iso2 = lang.iso2;
        const nativeName = lang.native_name ?? '';
        const flag = lang.flag ?? '';
        const locales = lang.locales !== undefined ? lang.locales.join(', ') : '';
        const isDefault = lang.is_default === true;
        const isEnabled = lang.enabled !== false;
        const iso3 = lang.iso3 ?? '';
        const locale = lang.locales?.[0] ?? '';

        const flagTd = document.createElement('td');
        if (flag !== '') {
            const img = document.createElement('img');
            img.src = flag;
            img.alt = '';
            img.className = 'bs-lang-table__flag';
            flagTd.appendChild(img);
        } else {
            const span = document.createElement('span');
            span.className = 'bs-lang-table__flag-placeholder';
            span.textContent = iso2.toUpperCase();
            flagTd.appendChild(span);
        }

        const codeTd = document.createElement('td');
        const code = document.createElement('code');
        code.textContent = iso2;
        codeTd.appendChild(code);

        const nameTd = document.createElement('td');
        nameTd.textContent = nativeName;

        const localeTd = document.createElement('td');
        localeTd.textContent = locales;

        const defaultTd = document.createElement('td');
        if (isDefault) {
            defaultTd.innerHTML = '<span class="bs-lang-table__badge bs-lang-table__badge--default">Default</span>';
        } else {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'button button-small bs-lang-set-default';
            btn.textContent = 'Set Default';
            defaultTd.appendChild(btn);
        }

        const enabledTd = document.createElement('td');
        const label = document.createElement('label');
        label.className = 'bs-lang-toggle';
        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox';
        checkbox.className = 'bs-lang-toggle__input bs-lang-enable-toggle';
        checkbox.checked = isEnabled;
        if (isDefault) {
            checkbox.disabled = true;
        }
        const slider = document.createElement('span');
        slider.className = 'bs-lang-toggle__slider';
        label.appendChild(checkbox);
        label.appendChild(slider);
        enabledTd.appendChild(label);

        const actionsTd = document.createElement('td');
        const editBtn = document.createElement('button');
        editBtn.type = 'button';
        editBtn.className = 'button button-small bs-lang-edit';
        editBtn.dataset.iso2 = iso2;
        editBtn.dataset.iso3 = iso3;
        editBtn.dataset.nativeName = nativeName;
        editBtn.dataset.locale = locale;
        editBtn.dataset.flag = flag;
        editBtn.title = 'Edit';
        editBtn.textContent = 'Edit';
        actionsTd.appendChild(editBtn);

        if (!isDefault) {
            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'button button-small bs-lang-remove';
            removeBtn.title = 'Remove';
            removeBtn.textContent = '\u00D7';
            actionsTd.appendChild(removeBtn);
        }

        row.appendChild(flagTd);
        row.appendChild(codeTd);
        row.appendChild(nameTd);
        row.appendChild(localeTd);
        row.appendChild(defaultTd);
        row.appendChild(enabledTd);
        row.appendChild(actionsTd);

        return row;
    }

    /* ═══ Edit Language Modal ═══ */

    private openEditModal(button: HTMLElement): void {
        const modal = document.getElementById('bs_lang_edit_modal');
        if (modal === null) {
            return;
        }

        this.setInputValue('bs_edit_iso2', button.dataset.iso2 ?? '');
        const isoBadge = document.getElementById('bs_edit_iso2_badge');
        if (isoBadge !== null) {
            isoBadge.textContent = (button.dataset.iso2 ?? '').toUpperCase();
        }
        this.setInputValue('bs_edit_native_name', button.dataset.nativeName ?? '');
        this.setInputValue('bs_edit_iso3', button.dataset.iso3 ?? '');
        this.setInputValue('bs_edit_locale', button.dataset.locale ?? '');
        this.setInputValue('bs_edit_flag', button.dataset.flag ?? '');

        const preview = document.getElementById('bs_edit_flag_preview');
        const removeBtn = document.getElementById('bs_edit_flag_remove');
        const flag = button.dataset.flag ?? '';

        if (flag !== '' && preview instanceof HTMLImageElement && removeBtn !== null) {
            preview.src = flag;
            preview.style.display = 'block';
            removeBtn.style.display = 'inline-block';
        } else {
            if (preview !== null) {
                preview.style.display = 'none';
            }
            if (removeBtn !== null) {
                removeBtn.style.display = 'none';
            }
        }

        const status = document.getElementById('bs_edit_status');
        if (status !== null) {
            status.textContent = '';
        }

        modal.style.display = 'flex';
    }

    private closeEditModal(): void {
        const modal = document.getElementById('bs_lang_edit_modal');
        if (modal !== null) {
            modal.style.display = 'none';
        }
    }

    private async handleUpdateLanguage(e: SubmitEvent): Promise<void> {
        e.preventDefault();

        const iso2 = this.trimmedInputValue('bs_edit_iso2');
        const nativeName = this.trimmedInputValue('bs_edit_native_name');
        const iso3 = this.trimmedInputValue('bs_edit_iso3').toLowerCase();
        const locale = this.trimmedInputValue('bs_edit_locale');
        const flag = this.trimmedInputValue('bs_edit_flag');

        if (iso2 === '' || nativeName === '') {
            return;
        }

        const data = { iso2, iso3, native_name: nativeName, locale, flag };
        const result = await this.ajaxPost<AddLanguageData>('bs_admin_update_language', JSON.stringify(data));

        if (result.success) {
            window.bsToast?.show(ajaxMessage(result, 'Language updated.'), 'success');
            this.updateLanguageRow(iso2, { iso2, iso3, native_name: nativeName, locale, flag });
            this.closeEditModal();
        } else {
            const type = result.data?.type ?? 'error';
            window.bsToast?.show(
                ajaxMessage(result, 'Failed to update language.'),
                type === 'warning' ? type : 'error'
            );
        }
    }

    /* ═══ B) Translation Editor ═══ */

    private initTranslationEditor(): void {
        void this.loadTranslationKeys();

        const search = document.getElementById('bs_trans_search');
        if (search instanceof HTMLInputElement) {
            search.addEventListener('input', () => {
                this.filterKeys(search.value);
            });
        }

        document.getElementById('bs_trans_add_key')?.addEventListener('click', () => {
            this.openAddKeyModal();
        });

        this.initAddKeyModal();

        document.getElementById('bs_trans_delete_key')?.addEventListener('click', () => {
            void this.deleteCurrentKey();
        });
        document.getElementById('bs_trans_type_singular')?.addEventListener('click', () => {
            this.toggleKeyType('singular');
        });
        document.getElementById('bs_trans_type_plural')?.addEventListener('click', () => {
            this.toggleKeyType('plural');
        });
        document.getElementById('bs_trans_export')?.addEventListener('click', () => {
            void this.exportTranslations();
        });
        document.getElementById('bs_trans_import')?.addEventListener('click', () => {
            document.getElementById('bs_trans_import_file')?.click();
        });

        const importFile = document.getElementById('bs_trans_import_file');
        if (importFile instanceof HTMLInputElement) {
            importFile.addEventListener('change', (e) => {
                void this.importTranslations(e);
            });
        }
    }

    private async loadTranslationKeys(): Promise<void> {
        const result = await this.ajaxPostSimple<TranslationData>('bs_admin_get_translation_keys');
        if (result.success && result.data.keys !== undefined) {
            this.allKeys = result.data.keys;
            this.renderKeyList(this.allKeys);
        }
    }

    private renderKeyList(keys: readonly string[]): void {
        const list = document.getElementById('bs_trans_key_list');
        if (list === null) {
            return;
        }

        list.innerHTML = '';
        const max = 500;
        const len = Math.min(keys.length, max);

        for (let i = 0; i < len; i++) {
            const key = keys[i];
            if (key === undefined) {
                continue;
            }
            const li = document.createElement('li');
            li.className = 'bs-trans-editor__key-item';
            li.textContent = key;
            li.dataset.key = key;

            if (key === this.currentTransKey) {
                li.classList.add('bs-trans-editor__key-item--active');
            }

            li.addEventListener('click', () => {
                void this.selectKey(key);
            });
            list.appendChild(li);
        }

        if (keys.length === 0) {
            list.innerHTML = '<li class="bs-trans-editor__key-empty">No keys found</li>';
        }
    }

    private filterKeys(query: string): void {
        const lower = query.toLowerCase();
        const filtered = this.allKeys.filter((k) => k.toLowerCase().includes(lower));
        this.renderKeyList(filtered);
    }

    private async selectKey(key: string): Promise<void> {
        this.currentTransKey = key;

        const placeholder = document.getElementById('bs_trans_placeholder');
        const fields = document.getElementById('bs_trans_fields');
        const header = document.getElementById('bs_trans_current_key');

        if (placeholder !== null) {
            placeholder.style.display = 'none';
        }
        if (fields !== null) {
            fields.style.display = 'block';
        }
        if (header !== null) {
            header.textContent = key;
        }

        this.renderKeyList(
            this.allKeys.filter((k) => {
                const search = document.getElementById('bs_trans_search');
                const val = search instanceof HTMLInputElement ? search.value : '';
                return val === '' || k.toLowerCase().includes(val.toLowerCase());
            })
        );

        const container = document.getElementById('bs_trans_lang_fields');
        if (container === null) {
            return;
        }

        container.innerHTML = '<p>Loading...</p>';

        const result = await this.ajaxPostSimple<TranslationData>('bs_admin_export_translations');
        if (!result.success) {
            container.innerHTML = '<p>Error loading translations.</p>';
            return;
        }

        const translations = result.data.translations ?? {};
        const languages = result.data.languages ?? [];

        this.currentKeyIsPlural = this.detectPluralKey(languages, translations, key);
        this.updateToggleUI();

        container.innerHTML = '';
        this.renderTranslationFields(container, languages, translations, key);
        this.detectPlaceholders();
    }

    private detectPluralKey(
        languages: readonly { iso2: string }[],
        translations: Readonly<Record<string, Record<string, string | TranslationValueObject>>>,
        key: string
    ): boolean {
        const maxDetect = 50;
        const len = Math.min(languages.length, maxDetect);
        for (let i = 0; i < len; i++) {
            const lang = languages[i];
            if (lang === undefined) {
                continue;
            }
            const val = translations[lang.iso2]?.[key];
            if (typeof val === 'object') {
                return true;
            }
        }
        return false;
    }

    private renderTranslationFields(
        container: HTMLElement,
        languages: readonly { readonly iso2: string; readonly native_name: string }[],
        translations: Readonly<Record<string, Record<string, string | TranslationValueObject>>>,
        key: string
    ): void {
        const showPlural = this.currentKeyIsPlural;
        const max = 50;
        const len = Math.min(languages.length, max);

        for (let i = 0; i < len; i++) {
            const lang = languages[i];
            if (lang === undefined) {
                continue;
            }
            const { iso2 } = lang;
            const value = translations[iso2]?.[key];

            let singularVal = '';
            const pluralVals: Record<PluralForm, string> = { zero: '', one: '', two: '', few: '', many: '', other: '' };

            if (typeof value === 'string') {
                singularVal = value;
            } else if (typeof value === 'object') {
                singularVal = value.singular ?? '';
                for (const f of PLURAL_FORMS) {
                    pluralVals[f] = value[f] ?? '';
                }
            }

            const fieldWrap = document.createElement('div');
            fieldWrap.className = 'bs-trans-editor__lang-field';

            const label = document.createElement('label');
            label.textContent = `${lang.native_name} (${iso2})`;
            fieldWrap.appendChild(label);

            const singularWrap = document.createElement('div');
            singularWrap.className = 'bs-trans-editor__singular-wrap';
            singularWrap.style.display = showPlural ? 'none' : 'block';

            const singularInput = document.createElement('input');
            singularInput.type = 'text';
            singularInput.value = singularVal;
            singularInput.dataset.iso2 = iso2;
            singularInput.dataset.singular = 'true';
            singularInput.addEventListener('input', () => {
                this.debounceSaveTranslation(key, iso2);
                this.detectPlaceholders();
            });

            singularWrap.appendChild(singularInput);
            fieldWrap.appendChild(singularWrap);

            const pluralWrap = document.createElement('div');
            pluralWrap.className = 'bs-trans-editor__plural-wrap';
            pluralWrap.style.display = showPlural ? 'block' : 'none';

            for (const form of PLURAL_FORMS) {
                const formWrap = document.createElement('div');
                formWrap.className = 'bs-trans-editor__plural-form';

                const formLabel = document.createElement('span');
                formLabel.className = 'bs-trans-editor__plural-label';
                formLabel.textContent = form;

                const input = document.createElement('input');
                input.type = 'text';
                input.value = pluralVals[form];
                input.dataset.iso2 = iso2;
                input.dataset.form = form;
                input.dataset.plural = 'true';
                input.addEventListener('input', () => {
                    this.debounceSaveTranslation(key, iso2);
                    this.detectPlaceholders();
                });

                formWrap.appendChild(formLabel);
                formWrap.appendChild(input);
                pluralWrap.appendChild(formWrap);
            }

            fieldWrap.appendChild(pluralWrap);
            container.appendChild(fieldWrap);
        }
    }

    private debounceSaveTranslation(key: string, iso2: string): void {
        if (this.debounceTimer !== null) {
            clearTimeout(this.debounceTimer);
        }
        this.debounceTimer = setTimeout(() => {
            void this.saveTranslation(key, iso2);
        }, 500);
    }

    private async saveTranslation(key: string, iso2: string): Promise<void> {
        const container = document.getElementById('bs_trans_lang_fields');
        if (container === null) {
            return;
        }

        const singularInput = container.querySelector<HTMLInputElement>(`input[data-iso2="${iso2}"][data-singular]`);
        const singularVal = singularInput?.value ?? '';

        const pluralInputs = container.querySelectorAll<HTMLInputElement>(
            `input[data-iso2="${iso2}"][data-plural="true"]`
        );
        const pluralVals: Record<string, string> = {};
        const max = 6;
        const len = Math.min(pluralInputs.length, max);

        for (let i = 0; i < len; i++) {
            const input = pluralInputs[i];
            if (input === undefined) {
                continue;
            }
            const form = input.dataset.form ?? '';
            pluralVals[form] = input.value;
        }

        let value: string | Record<string, string>;
        if (this.currentKeyIsPlural) {
            const obj: Record<string, string> = { singular: singularVal };
            for (const form of PLURAL_FORMS) {
                if (pluralVals[form] !== undefined && pluralVals[form] !== '') {
                    obj[form] = pluralVals[form];
                }
            }
            value = obj;
        } else {
            value = singularVal;
        }

        const result = await this.ajaxPost('bs_admin_save_translation', JSON.stringify({ key, iso2, value }));

        if (result.success) {
            window.bsToast?.show('Saved', 'success');
        } else {
            window.bsToast?.show(ajaxMessage(result, 'Error saving translation.'), 'error');
        }
    }

    private initAddKeyModal(): void {
        const modal = document.getElementById('bs_add_key_modal');
        if (modal === null) {
            return;
        }
        modal.querySelector('.bs-add-key-modal__backdrop')?.addEventListener('click', () => {
            this.closeAddKeyModal();
        });
        document.getElementById('bs_add_key_cancel')?.addEventListener('click', () => {
            this.closeAddKeyModal();
        });
        document.getElementById('bs_add_key_confirm')?.addEventListener('click', () => {
            void this.addTranslationKey();
        });
        const input = document.getElementById('bs_add_key_input');
        if (input instanceof HTMLInputElement) {
            input.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    void this.addTranslationKey();
                }
                if (e.key === 'Escape') {
                    this.closeAddKeyModal();
                }
            });
        }
    }

    private openAddKeyModal(): void {
        const modal = document.getElementById('bs_add_key_modal');
        if (modal === null) {
            return;
        }
        modal.style.display = 'flex';
        const input = document.getElementById('bs_add_key_input');
        if (input instanceof HTMLInputElement) {
            input.value = '';
            input.focus();
        }
    }

    private closeAddKeyModal(): void {
        const modal = document.getElementById('bs_add_key_modal');
        if (modal !== null) {
            modal.style.display = 'none';
        }
    }

    private async addTranslationKey(): Promise<void> {
        const input = document.getElementById('bs_add_key_input');
        const key = input instanceof HTMLInputElement ? input.value : '';
        if (key.trim() === '') {
            return;
        }

        const cleanKey = key
            .trim()
            .toUpperCase()
            .replaceAll(/[^A-Z0-9_]/g, '_');

        const formData = new FormData();
        formData.append('action', 'bs_admin_add_translation_key');
        formData.append('nonce', this.nonce);
        formData.append('key', cleanKey);

        const result = await this.ajaxPostForm(formData);

        if (result.success) {
            this.closeAddKeyModal();
            await this.loadTranslationKeys();
            void this.selectKey(cleanKey);
        }
    }

    private async deleteCurrentKey(): Promise<void> {
        if (this.currentTransKey === '') {
            return;
        }

        if (!confirm(`Delete key "${this.currentTransKey}" from all languages?`)) {
            return;
        }

        const formData = new FormData();
        formData.append('action', 'bs_admin_delete_translation_key');
        formData.append('nonce', this.nonce);
        formData.append('key', this.currentTransKey);

        const result = await this.ajaxPostForm(formData);

        if (result.success) {
            this.currentTransKey = '';
            const placeholder = document.getElementById('bs_trans_placeholder');
            const fields = document.getElementById('bs_trans_fields');
            if (placeholder !== null) {
                placeholder.style.display = 'block';
            }
            if (fields !== null) {
                fields.style.display = 'none';
            }
            await this.loadTranslationKeys();
        }
    }

    private updateToggleUI(): void {
        const singularBtn = document.getElementById('bs_trans_type_singular');
        const pluralBtn = document.getElementById('bs_trans_type_plural');
        if (singularBtn === null || pluralBtn === null) {
            return;
        }

        if (this.currentKeyIsPlural) {
            singularBtn.classList.remove('bs-trans-type-toggle__btn--active');
            pluralBtn.classList.add('bs-trans-type-toggle__btn--active');
        } else {
            singularBtn.classList.add('bs-trans-type-toggle__btn--active');
            pluralBtn.classList.remove('bs-trans-type-toggle__btn--active');
        }
    }

    private toggleKeyType(newType: 'singular' | 'plural'): void {
        const isPlural = newType === 'plural';
        if (isPlural === this.currentKeyIsPlural) {
            return;
        }

        this.currentKeyIsPlural = isPlural;
        this.updateToggleUI();

        const container = document.getElementById('bs_trans_lang_fields');
        if (container === null) {
            return;
        }

        const singularWraps = container.querySelectorAll<HTMLElement>('.bs-trans-editor__singular-wrap');
        const pluralWraps = container.querySelectorAll<HTMLElement>('.bs-trans-editor__plural-wrap');
        const maxWraps = 50;

        for (let i = 0; i < Math.min(singularWraps.length, maxWraps); i++) {
            const wrap = singularWraps[i];
            if (wrap !== undefined) {
                wrap.style.display = isPlural ? 'none' : 'block';
            }
        }
        for (let i = 0; i < Math.min(pluralWraps.length, maxWraps); i++) {
            const wrap = pluralWraps[i];
            if (wrap !== undefined) {
                wrap.style.display = isPlural ? 'block' : 'none';
            }
        }

        this.detectPlaceholders();
    }

    private detectPlaceholders(): void {
        const container = document.getElementById('bs_trans_lang_fields');
        if (container === null) {
            return;
        }

        const inputs = container.querySelectorAll<HTMLInputElement>('input[type="text"]');
        const placeholders = new Set<string>();
        const pattern = /##([a-zA-Z0-9_]+)##/g;
        const maxInputs = 500;
        const len = Math.min(inputs.length, maxInputs);

        for (let i = 0; i < len; i++) {
            const input = inputs[i];
            if (input === undefined) {
                continue;
            }
            pattern.lastIndex = 0;
            let match: RegExpExecArray | null;
            while ((match = pattern.exec(input.value)) !== null) {
                if (match[1] !== undefined) {
                    placeholders.add(match[1]);
                }
            }
        }

        this.renderPlaceholderBadges(placeholders);
    }

    private renderPlaceholderBadges(placeholders: ReadonlySet<string>): void {
        const wrapper = document.getElementById('bs_trans_placeholders');
        const list = document.getElementById('bs_trans_placeholder_list');
        if (wrapper === null || list === null) {
            return;
        }

        if (placeholders.size === 0) {
            wrapper.style.display = 'none';
            return;
        }

        wrapper.style.display = 'flex';
        list.innerHTML = '';
        const maxBadges = 20;
        let badgeCount = 0;
        for (const name of placeholders) {
            if (badgeCount >= maxBadges) {
                break;
            }
            badgeCount++;
            const badge = document.createElement('span');
            badge.className = 'bs-trans-placeholders__badge';
            badge.textContent = `##${name}##`;
            list.appendChild(badge);
        }
    }

    private async exportTranslations(): Promise<void> {
        const result = await this.ajaxPostSimple<TranslationData>('bs_admin_export_translations');
        if (result.success) {
            const blob = new Blob([JSON.stringify(result.data, null, 2)], { type: 'application/json' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'bs-translations-export.json';
            a.click();
            URL.revokeObjectURL(url);
        }
    }

    private async importTranslations(e: Event): Promise<void> {
        if (!(e.target instanceof HTMLInputElement)) {
            return;
        }
        const target = e.target;
        const file = target.files?.[0];
        if (file === undefined) {
            return;
        }

        const text = await file.text();
        const result = await this.ajaxPost('bs_admin_import_translations', text);

        if (result.success) {
            window.bsToast?.show(ajaxMessage(result, 'Translations imported.'), 'success');
            window.location.reload();
        } else {
            window.bsToast?.show(ajaxMessage(result, 'Import failed.'), 'error');
        }

        target.value = '';
    }

    /* ═══ C) Page Translations ═══ */

    private initPageTranslations(): void {
        const filter = document.getElementById('bs_page_lang_filter');
        if (!(filter instanceof HTMLSelectElement)) {
            return;
        }

        filter.addEventListener('change', () => {
            void this.loadPagesForLanguage(filter.value);
        });

        if (filter.value !== '') {
            void this.loadPagesForLanguage(filter.value);
        }
    }

    private async loadPagesForLanguage(iso2: string): Promise<void> {
        const container = document.getElementById('bs_page_list');
        if (container === null) {
            return;
        }

        container.innerHTML = '<p class="bs-page-trans__loading">Loading pages...</p>';

        const formData = new FormData();
        formData.append('action', 'bs_admin_get_pages_by_language');
        formData.append('nonce', this.nonce);
        formData.append('iso2', iso2);

        const result = await this.ajaxPostForm<PageTranslationsData>(formData);

        if (!result.success) {
            container.innerHTML = '<p>Error loading pages.</p>';
            return;
        }

        const pages = result.data.pages ?? [];
        container.innerHTML = '';

        if (pages.length === 0) {
            container.innerHTML = '<p>No pages found for this language.</p>';
            return;
        }

        const max = 200;
        const len = Math.min(pages.length, max);
        for (let i = 0; i < len; i++) {
            const page = pages[i];
            if (page !== undefined) {
                container.appendChild(this.buildPageCard(page, pages));
            }
        }
    }

    private buildPageCard(page: PageTranslation, allPages: readonly PageTranslation[]): HTMLElement {
        const card = document.createElement('div');
        card.className = 'bs-page-trans__card';

        const header = document.createElement('div');
        header.className = 'bs-page-trans__card-header';

        const titleEl = document.createElement('strong');
        titleEl.className = 'bs-page-trans__card-title';
        titleEl.textContent = page.title;

        const statusBadge = document.createElement('span');
        statusBadge.className = `bs-page-trans__card-status bs-page-trans__card-status--${this.escapeAttr(page.status)}`;
        statusBadge.textContent = page.status;

        const slugDisplay = document.createElement('span');
        slugDisplay.className = 'bs-page-trans__card-slug';
        slugDisplay.textContent = `/${page.slug ?? ''}/`;

        const headerActions = document.createElement('span');
        headerActions.className = 'bs-page-trans__card-actions';

        const quickEditBtn = document.createElement('button');
        quickEditBtn.type = 'button';
        quickEditBtn.className = 'button button-small bs-page-trans__quick-edit-btn';
        quickEditBtn.textContent = 'Quick Edit';
        headerActions.appendChild(quickEditBtn);

        if (page.edit_url !== undefined && page.edit_url !== '') {
            const wpLink = document.createElement('a');
            wpLink.href = page.edit_url;
            wpLink.className = 'button button-small';
            wpLink.target = '_blank';
            wpLink.textContent = 'Edit in WP';
            wpLink.addEventListener('click', (e) => {
                e.stopPropagation();
            });
            headerActions.appendChild(wpLink);
        }

        header.appendChild(titleEl);
        header.appendChild(statusBadge);
        header.appendChild(slugDisplay);
        header.appendChild(headerActions);

        const editPanel = this.buildPageEditPanel(page, allPages, titleEl, slugDisplay, quickEditBtn);

        card.appendChild(header);
        card.appendChild(editPanel);

        quickEditBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            const isOpen = editPanel.style.display !== 'none';
            editPanel.style.display = isOpen ? 'none' : 'flex';
            quickEditBtn.textContent = isOpen ? 'Quick Edit' : 'Close';
        });

        return card;
    }

    private buildPageEditPanel(
        page: PageTranslation,
        allPages: readonly PageTranslation[],
        titleEl: HTMLElement,
        slugDisplay: HTMLElement,
        quickEditBtn: HTMLButtonElement
    ): HTMLElement {
        const editPanel = document.createElement('div');
        editPanel.className = 'bs-page-trans__quick-edit';
        editPanel.style.display = 'none';

        const { titleInput, slugInput, parentSelect } = this.buildEditInputs(page, allPages);

        const btnRow = document.createElement('div');
        btnRow.className = 'bs-page-trans__quick-edit-buttons';
        const saveBtn = document.createElement('button');
        saveBtn.type = 'button';
        saveBtn.className = 'button button-primary button-small bs-page-trans__save';
        saveBtn.textContent = 'Save';
        const cancelBtn = document.createElement('button');
        cancelBtn.type = 'button';
        cancelBtn.className = 'button button-small bs-page-trans__cancel';
        cancelBtn.textContent = 'Cancel';
        btnRow.appendChild(saveBtn);
        btnRow.appendChild(cancelBtn);

        editPanel.appendChild(this.wrapInputGroup('Title:', titleInput));
        editPanel.appendChild(this.wrapInputGroup('Slug:', slugInput));
        editPanel.appendChild(this.wrapInputGroup('Parent:', parentSelect));
        editPanel.appendChild(btnRow);

        const currentPage = { parent_id: page.parent_id ?? 0 };

        cancelBtn.addEventListener('click', () => {
            titleInput.value = titleEl.textContent;
            slugInput.value = slugDisplay.textContent.replaceAll(/^\/|\/$/g, '');
            parentSelect.value = String(currentPage.parent_id);
            editPanel.style.display = 'none';
            quickEditBtn.textContent = 'Quick Edit';
        });

        saveBtn.addEventListener('click', () => {
            void this.savePageTranslation(
                page,
                titleInput,
                slugInput,
                parentSelect,
                titleEl,
                slugDisplay,
                editPanel,
                quickEditBtn,
                saveBtn,
                currentPage
            );
        });

        return editPanel;
    }

    private buildEditInputs(
        page: PageTranslation,
        allPages: readonly PageTranslation[]
    ): { titleInput: HTMLInputElement; slugInput: HTMLInputElement; parentSelect: HTMLSelectElement } {
        const titleInput = document.createElement('input');
        titleInput.type = 'text';
        titleInput.className = 'bs-page-trans__title';
        titleInput.value = page.title;

        const slugInput = document.createElement('input');
        slugInput.type = 'text';
        slugInput.className = 'bs-page-trans__slug';
        slugInput.value = page.slug ?? '';

        const parentSelect = document.createElement('select');
        parentSelect.className = 'bs-page-trans__parent';
        const noneOption = document.createElement('option');
        noneOption.value = '0';
        noneOption.textContent = '(no parent)';
        parentSelect.appendChild(noneOption);

        const maxOptions = 200;
        let optCount = 0;
        for (const p of allPages) {
            if (optCount >= maxOptions) {
                break;
            }
            if (p.id === page.id) {
                continue;
            }
            optCount++;
            const opt = document.createElement('option');
            opt.value = String(p.id);
            opt.textContent = p.title;
            if (p.id === page.parent_id) {
                opt.selected = true;
            }
            parentSelect.appendChild(opt);
        }

        return { titleInput, slugInput, parentSelect };
    }

    private wrapInputGroup(labelText: string, input: HTMLElement): HTMLElement {
        const group = document.createElement('div');
        group.className = 'bs-page-trans__quick-edit-group';
        const label = document.createElement('label');
        label.textContent = labelText;
        group.appendChild(label);
        group.appendChild(input);
        return group;
    }

    private async savePageTranslation(
        page: PageTranslation,
        titleInput: HTMLInputElement,
        slugInput: HTMLInputElement,
        parentSelect: HTMLSelectElement,
        titleEl: HTMLElement,
        slugDisplay: HTMLElement,
        editPanel: HTMLElement,
        quickEditBtn: HTMLButtonElement,
        saveBtn: HTMLButtonElement,
        currentPage: { parent_id: number }
    ): Promise<void> {
        saveBtn.disabled = true;
        saveBtn.textContent = 'Saving...';

        const res = await this.ajaxPost<PageSaveData>(
            'bs_admin_save_page_translation',
            JSON.stringify({
                post_id: page.id,
                title: titleInput.value,
                slug: slugInput.value,
                parent_id: parseInt(parentSelect.value, 10) || 0,
            })
        );

        saveBtn.disabled = false;
        saveBtn.textContent = 'Save';

        if (res.success) {
            const newTitle = res.data.title !== undefined && res.data.title !== '' ? res.data.title : titleInput.value;
            const newSlug = res.data.slug !== undefined && res.data.slug !== '' ? res.data.slug : slugInput.value;

            titleEl.textContent = newTitle;
            slugDisplay.textContent = `/${newSlug}/`;
            titleInput.value = newTitle;
            slugInput.value = newSlug;

            if (res.data.parent_id !== undefined) {
                currentPage.parent_id = res.data.parent_id;
                parentSelect.value = String(res.data.parent_id);
            }

            editPanel.style.display = 'none';
            quickEditBtn.textContent = 'Quick Edit';
        }
    }

    /* ═══ Helpers ═══ */

    private setInputValue(id: string, value: string): void {
        const el = document.getElementById(id);
        if (el instanceof HTMLInputElement || el instanceof HTMLSelectElement || el instanceof HTMLTextAreaElement) {
            el.value = value;
        }
    }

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
            const response = await fetch(this.ajaxUrl, { method: 'POST', body: formData });
            return (await response.json()) as AjaxResult<TData>;
        } catch (err) {
            const message = err instanceof Error ? err.message : 'Network error';
            return { success: false, data: { message } };
        }
    }

    private escapeHtml(str: string): string {
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }

    private escapeAttr(str: string): string {
        return str.replaceAll('"', '&quot;').replaceAll("'", '&#39;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');
    }
}
