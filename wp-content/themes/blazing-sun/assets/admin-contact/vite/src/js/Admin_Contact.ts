/**
 * Admin_Contact — Contact messaging admin panel.
 *
 * Handles messages list, mark read, delete, reply,
 * pointer CRUD, and badge count.
 */

import { escapeHtml } from '@admin-shared/html.ts';
import NoticeRenderer from '@admin-shared/NoticeRenderer.ts';

const MAX_MESSAGES = 100;
const MAX_REPLIES = 100;

interface Attachment {
    readonly url?: string;
    readonly name?: string;
    readonly type?: string;
}

interface Reply {
    readonly author_name: string;
    readonly body: string;
    readonly date: string;
}

interface Message {
    readonly id: number;
    readonly is_read: boolean;
    readonly date: string;
    readonly user_id: number;
    readonly sender_name: string;
    readonly sender_email: string;
    readonly sender_phone?: string;
    readonly body: string;
    readonly form_label?: string;
    readonly pointer?: string;
    readonly attachments?: readonly Attachment[];
    readonly replies?: readonly Reply[];
}

interface MessagesPage {
    readonly current_page: number;
    readonly total_pages: number;
    readonly messages: readonly Message[];
    readonly unread_count: number;
}

interface MessagesResponse {
    readonly success: boolean;
    readonly message?: string;
    readonly data?: MessagesPage;
}

interface MutationResponse {
    readonly success: boolean;
    readonly message?: string;
    readonly data?: { readonly count?: number };
}

interface FieldOption {
    readonly value: string;
    readonly label: string;
}

interface FieldCondition {
    field: string;
    operator: string;
    value: string;
}

interface FieldConditions {
    enabled: boolean;
    relation: string;
    rules: FieldCondition[];
}

interface FormField {
    id: string;
    type: string;
    label: string;
    name: string;
    placeholder: string;
    required: boolean;
    options: FieldOption[];
    conditions: FieldConditions;
    min: string;
    max: string;
    step: string;
    default: string;
    accept: string;
}

interface UploadSettings {
    readonly enabled?: boolean;
    readonly storage?: string;
    readonly s3?: {
        readonly bucket?: string;
        readonly access_key?: string;
        readonly secret_key?: string;
    };
}

interface FormSettings {
    readonly emails?: readonly string[];
    readonly logged_in_only?: boolean;
    readonly captcha_enabled?: boolean;
    readonly file_uploads?: UploadSettings;
}

interface ContactFormModel {
    readonly id: number | null;
    readonly title?: string;
    readonly settings?: FormSettings;
    readonly fields?: readonly FormField[];
}

interface ContactFormListItem {
    readonly id: number;
    readonly title?: string;
}

interface ContactFormAjaxResponse {
    readonly success: boolean;
    readonly data?: {
        readonly message?: string;
        readonly forms?: readonly ContactFormListItem[];
        readonly form?: ContactFormModel;
    };
}

export default class Admin_Contact {
    private readonly notices = new NoticeRenderer();
    private section: HTMLElement | null = null;
    private restUrl = '';
    private currentPage = 1;
    private userManagementEnabled = true;
    private emailEnabled = true;

    private builder: HTMLElement | null = null;
    private formListEl: HTMLElement | null = null;
    private editorWrap: HTMLElement | null = null;
    private fieldsListEl: HTMLElement | null = null;
    private currentFormId: number | null = null;
    private currentFields: FormField[] = [];
    private isNewForm = true;
    private forms: readonly ContactFormListItem[] = [];

    public initContact(): void {
        const section = document.querySelector<HTMLElement>('.bs-contact-admin');
        if (section === null) {
            return;
        }

        this.section = section;
        this.restUrl = section.getAttribute('data-rest-url') ?? '';
        this.syncSettingsFlags();

        this.initSubTabs();
        this.bindFilters();
        this.initFormBuilder();
        void this.loadUnreadCount();
        void this.loadMessages(1);

        section.addEventListener('bs-contact-settings-updated', () => {
            this.syncSettingsFlags();
            void this.loadMessages(this.currentPage);
        });
    }

    /* ── Sub-tab navigation ── */

    private initSubTabs(): void {
        if (this.section === null) {
            return;
        }
        const buttons = this.section.querySelectorAll<HTMLElement>('.bs-contact-tabs__btn');
        const MAX_TABS = 5;
        const len = Math.min(buttons.length, MAX_TABS);

        for (let i = 0; i < len; i++) {
            const btn = buttons[i];
            if (btn === undefined) {
                continue;
            }
            btn.addEventListener('click', () => {
                const tab = btn.getAttribute('data-tab') ?? '';
                this.switchTab(tab, buttons);
            });
        }
    }

    private switchTab(tab: string, buttons: NodeListOf<HTMLElement>): void {
        const MAX_TABS = 5;
        const len = Math.min(buttons.length, MAX_TABS);
        for (let i = 0; i < len; i++) {
            const btn = buttons[i];
            btn?.classList.toggle('bs-contact-tabs__btn--active', btn.getAttribute('data-tab') === tab);
        }

        const messagesPanel = document.getElementById('bs_contact_messages_panel');
        const configPanel = document.getElementById('bs_contact_config_panel');

        if (messagesPanel !== null) {
            messagesPanel.style.display = tab === 'messages' ? '' : 'none';
        }
        if (configPanel !== null) {
            configPanel.style.display = tab === 'config' ? '' : 'none';
        }
    }

    /* ── Filters ── */

    private bindFilters(): void {
        const pointerFilter = document.getElementById('bs_contact_form_filter');
        if (pointerFilter instanceof HTMLSelectElement) {
            pointerFilter.addEventListener('change', () => {
                this.currentPage = 1;
                void this.loadMessages(1);
            });
        }

        const statusFilter = document.getElementById('bs_contact_status_filter');
        if (statusFilter instanceof HTMLSelectElement) {
            statusFilter.addEventListener('change', () => {
                this.currentPage = 1;
                void this.loadMessages(1);
            });
        }
    }

    /* ── Messages ── */

    private async loadMessages(page: number): Promise<void> {
        const container = document.getElementById('bs_contact_messages_list');
        if (container === null) {
            return;
        }

        this.syncSettingsFlags();

        const pointerFilter = document.getElementById('bs_contact_form_filter');
        const statusFilter = document.getElementById('bs_contact_status_filter');

        const pointer = pointerFilter instanceof HTMLSelectElement ? pointerFilter.value : '';
        const status = statusFilter instanceof HTMLSelectElement ? statusFilter.value : 'all';

        const params = new URLSearchParams({ page: String(page), status });
        params.set('form_id', pointer !== '' ? pointer : '0');

        try {
            const response = await fetch(`${this.restUrl}/contact/messages?${params.toString()}`, {
                method: 'GET',
                headers: { 'X-WP-Nonce': this.getRestNonce() },
                credentials: 'same-origin',
            });

            const result = (await response.json()) as MessagesResponse;

            if (result.success && result.data !== undefined) {
                this.currentPage = result.data.current_page;
                this.renderMessagesList(result.data.messages, container);
                this.renderPagination(result.data);
                this.updateBadge(result.data.unread_count);
            } else {
                container.innerHTML = '<p class="bs-admin-no-items">Error loading messages.</p>';
            }
        } catch {
            container.innerHTML = '<p class="bs-admin-no-items">Network error.</p>';
        }
    }

    private renderMessagesList(messages: readonly Message[], container: HTMLElement): void {
        if (messages.length === 0) {
            container.innerHTML = '<p class="bs-admin-no-items">No messages found.</p>';
            return;
        }

        let html = '';
        const limit = Math.min(messages.length, MAX_MESSAGES);

        for (let i = 0; i < limit; i++) {
            const msg = messages[i];
            if (msg === undefined) {
                continue;
            }
            html += this.renderMessageCard(msg);
        }

        container.innerHTML = html;
        this.bindMessageActions();
    }

    private renderMessageCard(msg: Message): string {
        const readClass = msg.is_read ? 'bs-contact-card--read' : 'bs-contact-card--unread';
        const date = new Date(msg.date).toLocaleString();
        const hasUser = msg.user_id > 0;
        const canReplyToUser = this.userManagementEnabled && hasUser;
        const canReplyToGuest = this.emailEnabled && !hasUser && msg.sender_email !== '';
        const canReply = canReplyToUser || canReplyToGuest;

        let html = `<div class="bs-contact-card ${readClass}" data-id="${String(msg.id)}">`;
        html += '<div class="bs-contact-card__header">';
        html += `<strong>${escapeHtml(msg.sender_name)}</strong>`;
        html += `<span class="bs-contact-card__email">${escapeHtml(msg.sender_email)}</span>`;
        if (msg.sender_phone !== undefined && msg.sender_phone !== '') {
            html += `<span class="bs-contact-card__phone">${escapeHtml(msg.sender_phone)}</span>`;
        }
        html += `<span class="bs-contact-card__date">${escapeHtml(date)}</span>`;
        html += `<span class="bs-contact-card__pointer">${escapeHtml(msg.form_label ?? msg.pointer ?? '')}</span>`;
        html += '</div>';
        html += `<div class="bs-contact-card__body"><p>${escapeHtml(msg.body)}</p></div>`;

        if (msg.attachments !== undefined && msg.attachments.length > 0) {
            html += this.renderAttachments(msg.attachments);
        }

        if (msg.replies !== undefined && msg.replies.length > 0) {
            html += this.renderReplies(msg.replies);
        }

        html += '<div class="bs-contact-card__actions">';
        html += `<button type="button" class="button bs-contact-toggle-read" data-id="${String(msg.id)}" data-read="${msg.is_read ? '1' : '0'}">`;
        html += msg.is_read ? 'Mark Unread' : 'Mark Read';
        html += '</button>';

        if (canReply) {
            html += `<button type="button" class="button bs-contact-reply-btn" data-id="${String(msg.id)}">Reply</button>`;
        }

        html += `<button type="button" class="button bs-contact-delete-btn" data-id="${String(msg.id)}">Delete</button>`;
        html += '</div>';

        if (canReply) {
            html += `<div class="bs-contact-card__reply-form" id="bs_reply_form_${String(msg.id)}" style="display:none;">`;
            html +=
                '<textarea class="bs-admin-input bs-contact-reply-text" rows="3" placeholder="Type your reply..."></textarea>';
            html += `<button type="button" class="button button-primary bs-contact-send-reply" data-id="${String(msg.id)}">Send Reply</button>`;
            html += '</div>';
        }

        html += '</div>';
        return html;
    }

    private renderAttachments(attachments: readonly Attachment[]): string {
        let html = '<div class="bs-contact-card__attachments">';
        html += '<strong>Attachments:</strong>';
        html += '<ul class="bs-contact-card__attachments-list">';
        const attachLimit = Math.min(attachments.length, 10);
        for (let a = 0; a < attachLimit; a++) {
            const attachment = attachments[a];
            if (attachment?.url === undefined) {
                continue;
            }
            const name = attachment.name ?? attachment.url;
            if (this.isImageAttachment(attachment)) {
                html += '<li class="bs-contact-card__attachment bs-contact-card__attachment--image">';
                html += `<a class="bs-contact-card__attachment-link" href="${this.escapeAttr(attachment.url)}" target="_blank" rel="noopener">`;
                html += `<img class="bs-contact-card__attachment-img" src="${this.escapeAttr(attachment.url)}" alt="${this.escapeAttr(name)}">`;
                html += '</a>';
                html += `<span class="bs-contact-card__attachment-name">${escapeHtml(name)}</span>`;
                html += '</li>';
            } else {
                html += '<li class="bs-contact-card__attachment">';
                html += `<a class="bs-contact-card__attachment-link" href="${this.escapeAttr(attachment.url)}" target="_blank" rel="noopener">${escapeHtml(name)}</a>`;
                html += '</li>';
            }
        }
        html += '</ul></div>';
        return html;
    }

    private renderReplies(replies: readonly Reply[]): string {
        let html = '<div class="bs-contact-card__replies">';
        const replyLimit = Math.min(replies.length, MAX_REPLIES);
        for (let r = 0; r < replyLimit; r++) {
            const reply = replies[r];
            if (reply === undefined) {
                continue;
            }
            const replyDate = new Date(reply.date).toLocaleString();
            html += '<div class="bs-contact-card__reply">';
            html += `<strong>${escapeHtml(reply.author_name)}</strong>`;
            html += `<span class="bs-contact-card__reply-date">${escapeHtml(replyDate)}</span>`;
            html += `<p>${escapeHtml(reply.body)}</p>`;
            html += '</div>';
        }
        html += '</div>';
        return html;
    }

    private bindMessageActions(): void {
        if (this.section === null) {
            return;
        }
        const MAX_BTNS = 200;

        this.bindAction(this.section.querySelectorAll<HTMLElement>('.bs-contact-toggle-read'), MAX_BTNS, (btn) => {
            const id = parseInt(btn.getAttribute('data-id') ?? '0', 10);
            const isRead = btn.getAttribute('data-read') === '1';
            void this.markRead(id, !isRead);
        });

        this.bindAction(this.section.querySelectorAll<HTMLElement>('.bs-contact-delete-btn'), MAX_BTNS, (btn) => {
            const id = parseInt(btn.getAttribute('data-id') ?? '0', 10);
            void this.deleteMessage(id);
        });

        this.bindAction(this.section.querySelectorAll<HTMLElement>('.bs-contact-reply-btn'), MAX_BTNS, (btn) => {
            const id = parseInt(btn.getAttribute('data-id') ?? '0', 10);
            this.showReplyForm(id);
        });

        this.bindAction(this.section.querySelectorAll<HTMLElement>('.bs-contact-send-reply'), MAX_BTNS, (btn) => {
            const id = parseInt(btn.getAttribute('data-id') ?? '0', 10);
            const form = document.getElementById(`bs_reply_form_${String(id)}`);
            const textarea = form?.querySelector<HTMLTextAreaElement>('.bs-contact-reply-text');
            if (textarea !== null && textarea !== undefined) {
                void this.replyToMessage(id, textarea.value.trim());
            }
        });
    }

    private bindAction(elements: NodeListOf<HTMLElement>, max: number, handler: (el: HTMLElement) => void): void {
        const len = Math.min(elements.length, max);
        for (let i = 0; i < len; i++) {
            const el = elements[i];
            if (el !== undefined) {
                el.addEventListener('click', () => {
                    handler(el);
                });
            }
        }
    }

    private async markRead(messageId: number, isRead: boolean): Promise<void> {
        await this.doRestMutation('/contact/mark-read', { message_id: messageId, is_read: isRead });
    }

    private async deleteMessage(messageId: number): Promise<void> {
        await this.doRestMutation('/contact/delete', { message_id: messageId });
    }

    private showReplyForm(messageId: number): void {
        const form = document.getElementById(`bs_reply_form_${String(messageId)}`);
        if (form !== null) {
            form.style.display = form.style.display === 'none' ? '' : 'none';
        }
    }

    private async replyToMessage(messageId: number, body: string): Promise<void> {
        if (body === '') {
            this.notices.show('Reply cannot be empty.', 'error');
            return;
        }
        await this.doRestMutation('/contact/reply', { message_id: messageId, reply_body: body });
    }

    private async doRestMutation(path: string, payload: Record<string, unknown>): Promise<void> {
        try {
            const response = await fetch(this.restUrl + path, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': this.getRestNonce(),
                },
                credentials: 'same-origin',
                body: JSON.stringify(payload),
            });
            const result = (await response.json()) as MutationResponse;
            if (result.success) {
                this.notices.show(result.message ?? 'OK.', 'success');
                void this.loadMessages(this.currentPage);
            } else {
                this.notices.show(result.message ?? 'Error.', 'error');
            }
        } catch {
            this.notices.show('Network error.', 'error');
        }
    }

    private renderPagination(data: MessagesPage): void {
        const container = document.getElementById('bs_contact_pagination');
        if (container === null) {
            return;
        }

        if (data.total_pages <= 1) {
            container.innerHTML = '';
            return;
        }

        let html = '';
        const maxPages = Math.min(data.total_pages, 50);

        for (let i = 1; i <= maxPages; i++) {
            const activeClass = i === data.current_page ? ' bs-contact-pagination__btn--active' : '';
            html += `<button type="button" class="button bs-contact-pagination__btn${activeClass}" data-page="${String(i)}">${String(i)}</button>`;
        }

        container.innerHTML = html;

        const pageBtns = container.querySelectorAll<HTMLElement>('.bs-contact-pagination__btn');
        const len = Math.min(pageBtns.length, maxPages);

        for (let i = 0; i < len; i++) {
            const btn = pageBtns[i];
            if (btn !== undefined) {
                btn.addEventListener('click', () => {
                    const page = parseInt(btn.getAttribute('data-page') ?? '1', 10);
                    void this.loadMessages(page);
                });
            }
        }
    }

    /* ── Badge ── */

    private async loadUnreadCount(): Promise<void> {
        const nonceField = document.querySelector<HTMLInputElement>('#bs_admin_get_contact_messages_count_nonce');
        if (nonceField === null) {
            return;
        }

        const data = new URLSearchParams({
            nonce: nonceField.value,
            action: 'bs_admin_get_contact_messages_count',
        });

        try {
            const response = await fetch(ajaxurl, { method: 'POST', body: data });
            const result = (await response.json()) as MutationResponse;
            if (result.success && result.data?.count !== undefined) {
                this.updateBadge(result.data.count);
            }
        } catch {
            /* Silently fail */
        }
    }

    private updateBadge(count: number): void {
        const badge = document.getElementById('bs_unread_badge');
        if (badge === null) {
            return;
        }

        if (count > 0) {
            badge.textContent = String(count);
            badge.style.display = '';
        } else {
            badge.style.display = 'none';
        }
    }

    /* ── Form Builder ── */

    private initFormBuilder(): void {
        const builder = document.getElementById('bs_contact_form_builder');
        if (builder === null) {
            return;
        }

        this.builder = builder;
        this.formListEl = builder.querySelector('#bs_contact_form_list');
        this.editorWrap = builder.querySelector('#bs_contact_form_editor_wrap');
        this.fieldsListEl = builder.querySelector('#bs_contact_fields_list');

        this.bindFormBuilderActions();
        this.loadInitialForms();
    }

    private bindFormBuilderActions(): void {
        document.getElementById('bs_contact_form_add')?.addEventListener('click', (e) => {
            e.preventDefault();
            this.resetFormEditor(true);
        });
        document.getElementById('bs_contact_form_save')?.addEventListener('click', (e) => {
            e.preventDefault();
            void this.saveForm();
        });
        document.getElementById('bs_contact_form_delete')?.addEventListener('click', (e) => {
            e.preventDefault();
            void this.deleteForm();
        });
        document.getElementById('bs_contact_form_cancel')?.addEventListener('click', (e) => {
            e.preventDefault();
            this.cancelFormEdit();
        });
        document.getElementById('bs_contact_field_add')?.addEventListener('click', (e) => {
            e.preventDefault();
            this.addField();
        });

        document.getElementById('bs_contact_form_uploads')?.addEventListener('change', () => {
            this.updateUploadSettingsUI();
        });
        document.getElementById('bs_contact_form_upload_storage')?.addEventListener('change', () => {
            this.updateUploadSettingsUI();
        });
    }

    private loadInitialForms(): void {
        if (this.builder === null) {
            return;
        }
        let forms: unknown = [];
        try {
            forms = JSON.parse(this.builder.getAttribute('data-forms') ?? '[]');
        } catch {
            forms = [];
        }
        this.forms = Array.isArray(forms) ? (forms as ContactFormListItem[]) : [];
        this.renderFormList();
        this.hideEditor();
    }

    private renderFormList(): void {
        if (this.formListEl === null) {
            return;
        }

        if (this.forms.length === 0) {
            this.formListEl.innerHTML = '<p class="bs-admin-no-items">No forms created yet.</p>';
            return;
        }

        let html = '<ul class="bs-admin-form-list">';
        const limit = Math.min(this.forms.length, 50);
        for (let i = 0; i < limit; i++) {
            const form = this.forms[i];
            if (form === undefined) {
                continue;
            }
            const isActive = this.currentFormId === form.id;
            html += `<li class="bs-admin-form-item${isActive ? ' is-active' : ''}" data-id="${String(form.id)}">`;
            html += `<div class="bs-admin-form-item__title">${escapeHtml(form.title ?? 'Untitled Form')}</div>`;
            html += `<div class="bs-admin-form-item__meta">[bs_contact_form id="${String(form.id)}"]</div>`;
            html += `<button type="button" class="button bs-admin-form-edit" data-id="${String(form.id)}">Edit</button>`;
            html += '</li>';
        }
        html += '</ul>';
        this.formListEl.innerHTML = html;

        const editBtns = this.formListEl.querySelectorAll<HTMLElement>('.bs-admin-form-edit');
        for (const btn of editBtns) {
            btn.addEventListener('click', () => {
                const id = parseInt(btn.getAttribute('data-id') ?? '0', 10);
                if (Number.isFinite(id) && id > 0) {
                    void this.loadForm(id);
                }
            });
        }

        this.renderFormFilterOptions();
    }

    private renderFormFilterOptions(): void {
        const filter = document.getElementById('bs_contact_form_filter');
        if (!(filter instanceof HTMLSelectElement)) {
            return;
        }

        const current = filter.value;
        filter.innerHTML = '<option value="">All Forms</option>';

        const len = Math.min(this.forms.length, 50);
        for (let i = 0; i < len; i++) {
            const form = this.forms[i];
            if (form === undefined) {
                continue;
            }
            const option = document.createElement('option');
            option.value = String(form.id);
            option.textContent = form.title ?? 'Untitled Form';
            if (String(form.id) === current) {
                option.selected = true;
            }
            filter.appendChild(option);
        }
    }

    private async loadForm(formId: number): Promise<void> {
        const nonceField = document.querySelector<HTMLInputElement>(
            '#bs_contact_form_editor input[name="bs_admin_save_contact_form_nonce"]'
        );
        if (nonceField === null) {
            return;
        }

        const data = new URLSearchParams({
            action: 'bs_admin_get_contact_form',
            nonce: nonceField.value,
            form_id: String(formId),
        });

        try {
            const response = await fetch(ajaxurl, { method: 'POST', body: data });
            const result = (await response.json()) as { success: boolean; data?: ContactFormModel };
            if (!result.success || result.data === undefined) {
                this.notices.show('Unable to load form.', 'error');
                return;
            }
            this.applyFormData(result.data);
            this.showEditor();
        } catch {
            this.notices.show('Network error loading form.', 'error');
        }
    }

    private applyFormData(data: ContactFormModel): void {
        this.currentFormId = data.id ?? null;
        this.isNewForm = data.id === null;

        this.setInput('bs_contact_form_title', data.title ?? '');
        this.setInput('bs_contact_form_id', data.id !== null ? String(data.id) : '');
        this.setInput('bs_contact_form_shortcode', data.id !== null ? `[bs_contact_form id="${String(data.id)}"]` : '');

        const settings: FormSettings = data.settings ?? {};
        const emailsInput = document.getElementById('bs_contact_form_emails');
        if (emailsInput instanceof HTMLInputElement) {
            emailsInput.value = Array.isArray(settings.emails) ? settings.emails.join(', ') : '';
            if (!this.emailEnabled) {
                emailsInput.value = '';
                emailsInput.disabled = true;
                emailsInput.closest('.bs-admin-field')?.classList.add('bs-admin-field--disabled');
            } else {
                emailsInput.disabled = false;
                emailsInput.closest('.bs-admin-field')?.classList.remove('bs-admin-field--disabled');
            }
        }

        this.setCheckbox('bs_contact_form_logged_in', settings.logged_in_only === true);
        this.setCheckbox('bs_contact_form_captcha', settings.captcha_enabled === true);

        const uploads = settings.file_uploads;
        this.setCheckbox('bs_contact_form_uploads', uploads?.enabled === true);
        this.setInput('bs_contact_form_upload_storage', uploads?.storage ?? 'wordpress');
        this.setInput('bs_contact_form_s3_bucket', uploads?.s3?.bucket ?? '');
        this.setInput('bs_contact_form_s3_key', uploads?.s3?.access_key ?? '');
        this.setInput('bs_contact_form_s3_secret', uploads?.s3?.secret_key ?? '');

        this.updateUploadSettingsUI();

        this.currentFields = data.fields !== undefined ? data.fields.map((f) => ({ ...f })) : [];
        this.renderFields();
        this.renderFormList();
        this.updateFormActionButtons();
    }

    private setInput(id: string, value: string): void {
        const el = document.getElementById(id);
        if (el instanceof HTMLInputElement || el instanceof HTMLSelectElement || el instanceof HTMLTextAreaElement) {
            el.value = value;
        }
    }

    private setCheckbox(id: string, checked: boolean): void {
        const el = document.getElementById(id);
        if (el instanceof HTMLInputElement) {
            el.checked = checked;
        }
    }

    private updateUploadSettingsUI(): void {
        const uploadsToggle = document.getElementById('bs_contact_form_uploads');
        const uploadStorage = document.getElementById('bs_contact_form_upload_storage');
        const s3Bucket = document.getElementById('bs_contact_form_s3_bucket');
        const s3Key = document.getElementById('bs_contact_form_s3_key');
        const s3Secret = document.getElementById('bs_contact_form_s3_secret');

        const uploadsEnabled = uploadsToggle instanceof HTMLInputElement ? uploadsToggle.checked : false;
        const isS3 = uploadStorage instanceof HTMLSelectElement ? uploadStorage.value === 's3' : false;

        if (uploadStorage instanceof HTMLSelectElement) {
            uploadStorage.closest('.bs-admin-field')?.classList.toggle('bs-admin-field--disabled', !uploadsEnabled);
            uploadStorage.disabled = !uploadsEnabled;
        }

        for (const field of [s3Bucket, s3Key, s3Secret]) {
            if (field === null) {
                continue;
            }
            const shouldShow = uploadsEnabled && isS3;
            const wrapper = field.closest<HTMLElement>('.bs-admin-field');
            if (wrapper !== null) {
                wrapper.style.display = shouldShow ? '' : 'none';
            }
        }
    }

    private resetFormEditor(showEditor = false): void {
        this.currentFormId = null;
        this.currentFields = [];
        this.isNewForm = true;
        this.applyFormData({
            id: null,
            title: '',
            settings: {
                emails: [],
                logged_in_only: false,
                captcha_enabled: false,
                file_uploads: {
                    enabled: false,
                    storage: 'wordpress',
                    s3: { bucket: '', access_key: '', secret_key: '' },
                },
            },
            fields: [],
        });
        if (showEditor) {
            this.showEditor();
        } else {
            this.hideEditor();
        }
    }

    private addField(): void {
        this.currentFields.push(this.getDefaultField());
        this.renderFields();
    }

    private getDefaultField(): FormField {
        return {
            id: `field_${Math.random().toString(36).slice(2, 8)}`,
            type: 'text',
            label: 'New Field',
            name: `field_${String(this.currentFields.length + 1)}`,
            placeholder: '',
            required: false,
            options: [],
            conditions: { enabled: false, relation: 'all', rules: [] },
            min: '',
            max: '',
            step: '',
            default: '',
            accept: '',
        };
    }

    private renderFields(): void {
        if (this.fieldsListEl === null) {
            return;
        }

        if (this.currentFields.length === 0) {
            this.fieldsListEl.innerHTML = '<p class="bs-admin-no-items">No fields added yet.</p>';
            return;
        }

        const fieldOptions = this.getFieldOptionsList();
        let html = '';
        const limit = Math.min(this.currentFields.length, 200);
        for (let i = 0; i < limit; i++) {
            const field = this.currentFields[i];
            if (field === undefined) {
                continue;
            }
            html += this.renderFieldBlock(field, i, fieldOptions);
        }

        this.fieldsListEl.innerHTML = html;
        this.bindFieldEvents();
    }

    private renderFieldBlock(field: FormField, index: number, fieldOptions: readonly FieldOption[]): string {
        const optionsValue = field.options
            .map((opt) => (opt.value !== '' ? `${opt.value}|${opt.label}` : opt.label))
            .join('\n');
        const cond = field.conditions;
        const rules = cond.rules;

        let html = `<div class="bs-form-field" data-index="${String(index)}">`;
        html += '<div class="bs-form-field__row">';
        html += `<input type="text" class="bs-field-label" placeholder="Label" value="${this.escapeAttr(field.label)}">`;
        html += `<input type="text" class="bs-field-name" placeholder="name" value="${this.escapeAttr(field.name)}">`;
        html += `<select class="bs-field-type">${this.renderFieldTypeOptions(field.type)}</select>`;
        html += `<label class="bs-field-required"><input type="checkbox"${field.required ? ' checked' : ''}> Required</label>`;
        html += '</div>';
        html += '<div class="bs-form-field__row">';
        html += `<input type="text" class="bs-field-placeholder" placeholder="Placeholder" value="${this.escapeAttr(field.placeholder)}">`;
        html += `<input type="text" class="bs-field-default" placeholder="Default" value="${this.escapeAttr(field.default)}">`;
        html += '</div>';
        html += `<div class="bs-form-field__row bs-field-options"${this.typeNeedsOptions(field.type) ? '' : ' style="display:none;"'}>`;
        html += `<textarea class="bs-field-options-input" placeholder="value|Label per line">${escapeHtml(optionsValue)}</textarea>`;
        html += '</div>';
        html += `<div class="bs-form-field__row bs-field-range"${this.typeNeedsRange(field.type) ? '' : ' style="display:none;"'}>`;
        html += `<input type="number" class="bs-field-min" placeholder="Min" value="${this.escapeAttr(field.min)}">`;
        html += `<input type="number" class="bs-field-max" placeholder="Max" value="${this.escapeAttr(field.max)}">`;
        html += `<input type="number" class="bs-field-step" placeholder="Step" value="${this.escapeAttr(field.step)}">`;
        html += '</div>';
        html += `<div class="bs-form-field__row bs-field-accept"${field.type === 'file' ? '' : ' style="display:none;"'}>`;
        html += `<input type="text" class="bs-field-accept-input" placeholder="Allowed types (comma separated)" value="${this.escapeAttr(field.accept)}">`;
        html += '</div>';
        html += '<div class="bs-form-field__conditions">';
        html += `<label><input type="checkbox" class="bs-field-conditions-enabled"${cond.enabled ? ' checked' : ''}> Conditional logic</label>`;
        html += '<select class="bs-field-conditions-relation">';
        html += `<option value="all"${cond.relation === 'all' ? ' selected' : ''}>All rules</option>`;
        html += `<option value="any"${cond.relation === 'any' ? ' selected' : ''}>Any rule</option>`;
        html += '</select>';
        html += `<div class="bs-field-conditions-list">${this.renderConditionRows(rules, fieldOptions)}</div>`;
        html += '<button type="button" class="button bs-field-add-rule">Add Rule</button>';
        html += '</div>';
        html += '<div class="bs-form-field__actions">';
        html += '<button type="button" class="button bs-field-move-up">↑</button>';
        html += '<button type="button" class="button bs-field-move-down">↓</button>';
        html += '<button type="button" class="button bs-field-remove">Remove</button>';
        html += '</div>';
        html += '</div>';
        return html;
    }

    private renderFieldTypeOptions(selected: string): string {
        const types: readonly FieldOption[] = [
            { value: 'text', label: 'Text' },
            { value: 'email', label: 'Email' },
            { value: 'tel', label: 'Phone' },
            { value: 'url', label: 'URL' },
            { value: 'number', label: 'Number' },
            { value: 'textarea', label: 'Textarea' },
            { value: 'select', label: 'Select' },
            { value: 'radio', label: 'Radio' },
            { value: 'checkbox', label: 'Checkbox' },
            { value: 'checkbox_group', label: 'Checkbox Group' },
            { value: 'range', label: 'Range' },
            { value: 'date', label: 'Date' },
            { value: 'file', label: 'File Upload' },
            { value: 'hidden', label: 'Hidden' },
        ];

        let html = '';
        for (const t of types) {
            html += `<option value="${t.value}"${t.value === selected ? ' selected' : ''}>${t.label}</option>`;
        }
        return html;
    }

    private typeNeedsOptions(type: string): boolean {
        return type === 'select' || type === 'radio' || type === 'checkbox_group';
    }

    private typeNeedsRange(type: string): boolean {
        return type === 'number' || type === 'range';
    }

    private getFieldOptionsList(): readonly FieldOption[] {
        const options: FieldOption[] = [];
        for (const field of this.currentFields) {
            if (field.name === '') {
                continue;
            }
            options.push({ value: field.name, label: field.label !== '' ? field.label : field.name });
        }
        return options;
    }

    private renderConditionRows(rules: readonly FieldCondition[], fieldOptions: readonly FieldOption[]): string {
        if (rules.length === 0) {
            return '';
        }
        let html = '';
        for (let i = 0; i < rules.length; i++) {
            const rule = rules[i];
            if (rule === undefined) {
                continue;
            }
            html += `<div class="bs-field-condition" data-rule-index="${String(i)}">`;
            html += `<select class="bs-field-condition-field">${this.renderConditionFieldOptions(fieldOptions, rule.field)}</select>`;
            html += `<select class="bs-field-condition-operator">${this.renderConditionOperatorOptions(rule.operator)}</select>`;
            html += `<input type="text" class="bs-field-condition-value" value="${this.escapeAttr(rule.value)}">`;
            html += '<button type="button" class="button bs-field-remove-rule">Remove</button>';
            html += '</div>';
        }
        return html;
    }

    private renderConditionFieldOptions(options: readonly FieldOption[], selected: string): string {
        let html = '<option value="">Select field</option>';
        for (const opt of options) {
            html += `<option value="${this.escapeAttr(opt.value)}"${opt.value === selected ? ' selected' : ''}>${escapeHtml(opt.label)}</option>`;
        }
        return html;
    }

    private renderConditionOperatorOptions(selected: string): string {
        const ops: readonly FieldOption[] = [
            { value: 'equals', label: 'Equals' },
            { value: 'not_equals', label: 'Not equals' },
            { value: 'contains', label: 'Contains' },
            { value: 'greater', label: 'Greater than' },
            { value: 'less', label: 'Less than' },
            { value: 'checked', label: 'Is checked' },
            { value: 'not_checked', label: 'Is not checked' },
        ];
        let html = '';
        for (const op of ops) {
            html += `<option value="${op.value}"${op.value === selected ? ' selected' : ''}>${op.label}</option>`;
        }
        return html;
    }

    private bindFieldEvents(): void {
        if (this.fieldsListEl === null) {
            return;
        }
        const fieldEls = this.fieldsListEl.querySelectorAll<HTMLElement>('.bs-form-field');
        for (const el of fieldEls) {
            const index = parseInt(el.getAttribute('data-index') ?? '-1', 10);
            const field = this.currentFields[index];
            if (field === undefined) {
                continue;
            }
            this.wireFieldRow(el, field, index);
        }
    }

    private wireFieldRow(el: HTMLElement, field: FormField, index: number): void {
        const labelInput = el.querySelector<HTMLInputElement>('.bs-field-label');
        labelInput?.addEventListener('input', () => {
            field.label = labelInput.value;
            this.renderFormList();
        });

        const nameInput = el.querySelector<HTMLInputElement>('.bs-field-name');
        nameInput?.addEventListener('input', () => {
            field.name = nameInput.value;
        });

        const typeSelect = el.querySelector<HTMLSelectElement>('.bs-field-type');
        typeSelect?.addEventListener('change', () => {
            field.type = typeSelect.value;
            this.renderFields();
        });

        const requiredInput = el.querySelector<HTMLInputElement>('.bs-field-required input');
        requiredInput?.addEventListener('change', () => {
            field.required = requiredInput.checked;
        });

        const placeholderInput = el.querySelector<HTMLInputElement>('.bs-field-placeholder');
        placeholderInput?.addEventListener('input', () => {
            field.placeholder = placeholderInput.value;
        });

        const defaultInput = el.querySelector<HTMLInputElement>('.bs-field-default');
        defaultInput?.addEventListener('input', () => {
            field.default = defaultInput.value;
        });

        const optionsInput = el.querySelector<HTMLTextAreaElement>('.bs-field-options-input');
        optionsInput?.addEventListener('input', () => {
            field.options = this.parseOptions(optionsInput.value);
        });

        for (const [sel, prop] of [
            ['.bs-field-min', 'min'],
            ['.bs-field-max', 'max'],
            ['.bs-field-step', 'step'],
            ['.bs-field-accept-input', 'accept'],
        ] as const) {
            const input = el.querySelector<HTMLInputElement>(sel);
            input?.addEventListener('input', () => {
                field[prop] = input.value;
            });
        }

        const condEnabled = el.querySelector<HTMLInputElement>('.bs-field-conditions-enabled');
        condEnabled?.addEventListener('change', () => {
            field.conditions.enabled = condEnabled.checked;
        });

        const condRelation = el.querySelector<HTMLSelectElement>('.bs-field-conditions-relation');
        condRelation?.addEventListener('change', () => {
            field.conditions.relation = condRelation.value;
        });

        const addRuleBtn = el.querySelector<HTMLButtonElement>('.bs-field-add-rule');
        addRuleBtn?.addEventListener('click', (e) => {
            e.preventDefault();
            field.conditions.rules.push({ field: '', operator: 'equals', value: '' });
            this.renderFields();
        });

        this.wireConditionRows(el, field);
        this.wireFieldMovement(el, index);
    }

    private wireConditionRows(el: HTMLElement, field: FormField): void {
        const ruleRows = el.querySelectorAll<HTMLElement>('.bs-field-condition');
        for (const row of ruleRows) {
            const ruleIndex = parseInt(row.getAttribute('data-rule-index') ?? '-1', 10);
            const rule = field.conditions.rules[ruleIndex];
            if (rule === undefined) {
                continue;
            }
            const ruleField = row.querySelector<HTMLSelectElement>('.bs-field-condition-field');
            ruleField?.addEventListener('change', () => {
                rule.field = ruleField.value;
            });
            const ruleOperator = row.querySelector<HTMLSelectElement>('.bs-field-condition-operator');
            ruleOperator?.addEventListener('change', () => {
                rule.operator = ruleOperator.value;
            });
            const ruleValue = row.querySelector<HTMLInputElement>('.bs-field-condition-value');
            ruleValue?.addEventListener('input', () => {
                rule.value = ruleValue.value;
            });
            const removeRuleBtn = row.querySelector<HTMLButtonElement>('.bs-field-remove-rule');
            removeRuleBtn?.addEventListener('click', (e) => {
                e.preventDefault();
                field.conditions.rules.splice(ruleIndex, 1);
                this.renderFields();
            });
        }
    }

    private wireFieldMovement(el: HTMLElement, index: number): void {
        const moveUpBtn = el.querySelector<HTMLButtonElement>('.bs-field-move-up');
        moveUpBtn?.addEventListener('click', (e) => {
            e.preventDefault();
            if (index > 0) {
                const a = this.currentFields[index - 1];
                const b = this.currentFields[index];
                if (a !== undefined && b !== undefined) {
                    this.currentFields[index - 1] = b;
                    this.currentFields[index] = a;
                    this.renderFields();
                }
            }
        });

        const moveDownBtn = el.querySelector<HTMLButtonElement>('.bs-field-move-down');
        moveDownBtn?.addEventListener('click', (e) => {
            e.preventDefault();
            if (index < this.currentFields.length - 1) {
                const a = this.currentFields[index];
                const b = this.currentFields[index + 1];
                if (a !== undefined && b !== undefined) {
                    this.currentFields[index] = b;
                    this.currentFields[index + 1] = a;
                    this.renderFields();
                }
            }
        });

        const removeBtn = el.querySelector<HTMLButtonElement>('.bs-field-remove');
        removeBtn?.addEventListener('click', (e) => {
            e.preventDefault();
            this.currentFields.splice(index, 1);
            this.renderFields();
        });
    }

    private parseOptions(value: string): FieldOption[] {
        const lines = value.split('\n');
        const options: FieldOption[] = [];
        for (const raw of lines) {
            const line = raw.trim();
            if (line === '') {
                continue;
            }
            if (line.includes('|')) {
                const parts = line.split('|');
                const optValue = parts[0]?.trim() ?? '';
                const rest = parts.slice(1).join('|').trim();
                options.push({ value: optValue, label: rest !== '' ? rest : optValue });
            } else {
                options.push({ value: line, label: line });
            }
        }
        return options;
    }

    private async saveForm(): Promise<void> {
        const nonceField = document.querySelector<HTMLInputElement>(
            '#bs_contact_form_editor input[name="bs_admin_save_contact_form_nonce"]'
        );
        if (nonceField === null) {
            return;
        }

        const payload = this.collectFormPayload();

        const data = new URLSearchParams({
            action: 'bs_admin_save_contact_form',
            nonce: nonceField.value,
            input: JSON.stringify(payload),
        });

        try {
            const response = await fetch(ajaxurl, { method: 'POST', body: data });
            const result = (await response.json()) as ContactFormAjaxResponse;
            if (result.success && result.data !== undefined) {
                this.notices.show(result.data.message ?? 'Form saved.', 'success');
                if (result.data.forms !== undefined) {
                    this.forms = result.data.forms;
                }
                if (result.data.form !== undefined) {
                    this.applyFormData(result.data.form);
                }
                this.hideEditor();
            } else {
                this.notices.show(result.data?.message ?? 'Error saving form.', 'error');
            }
        } catch {
            this.notices.show('Network error.', 'error');
        }
    }

    private collectFormPayload(): {
        readonly id: number;
        readonly title: string;
        readonly settings: FormSettings;
        readonly fields: readonly FormField[];
    } {
        const titleInput = document.getElementById('bs_contact_form_title');
        const idInput = document.getElementById('bs_contact_form_id');
        const emailsInput = document.getElementById('bs_contact_form_emails');
        const loggedInToggle = document.getElementById('bs_contact_form_logged_in');
        const captchaToggle = document.getElementById('bs_contact_form_captcha');
        const uploadsToggle = document.getElementById('bs_contact_form_uploads');
        const uploadStorage = document.getElementById('bs_contact_form_upload_storage');
        const s3Bucket = document.getElementById('bs_contact_form_s3_bucket');
        const s3Key = document.getElementById('bs_contact_form_s3_key');
        const s3Secret = document.getElementById('bs_contact_form_s3_secret');

        const idStr = idInput instanceof HTMLInputElement ? idInput.value : '';

        return {
            id: idStr !== '' ? parseInt(idStr, 10) : 0,
            title: titleInput instanceof HTMLInputElement ? titleInput.value.trim() : '',
            settings: {
                emails:
                    emailsInput instanceof HTMLInputElement
                        ? emailsInput.value
                              .split(',')
                              .map((v) => v.trim())
                              .filter((v) => v.length > 0)
                        : [],
                logged_in_only: loggedInToggle instanceof HTMLInputElement && loggedInToggle.checked,
                captcha_enabled: captchaToggle instanceof HTMLInputElement && captchaToggle.checked,
                file_uploads: {
                    enabled: uploadsToggle instanceof HTMLInputElement && uploadsToggle.checked,
                    storage: uploadStorage instanceof HTMLSelectElement ? uploadStorage.value : 'wordpress',
                    s3: {
                        bucket: s3Bucket instanceof HTMLInputElement ? s3Bucket.value.trim() : '',
                        access_key: s3Key instanceof HTMLInputElement ? s3Key.value.trim() : '',
                        secret_key: s3Secret instanceof HTMLInputElement ? s3Secret.value.trim() : '',
                    },
                },
            },
            fields: this.currentFields,
        };
    }

    private async deleteForm(): Promise<void> {
        const idInput = document.getElementById('bs_contact_form_id');
        const nonceField = document.querySelector<HTMLInputElement>(
            '#bs_contact_form_editor input[name="bs_admin_save_contact_form_nonce"]'
        );
        if (!(idInput instanceof HTMLInputElement) || idInput.value === '' || nonceField === null) {
            return;
        }

        const data = new URLSearchParams({
            action: 'bs_admin_delete_contact_form',
            nonce: nonceField.value,
            form_id: idInput.value,
        });

        try {
            const response = await fetch(ajaxurl, { method: 'POST', body: data });
            const result = (await response.json()) as ContactFormAjaxResponse;
            if (result.success && result.data !== undefined) {
                this.notices.show(result.data.message ?? 'Form deleted.', 'success');
                this.forms = result.data.forms ?? [];
                this.resetFormEditor(false);
                this.renderFormList();
            } else {
                this.notices.show(result.data?.message ?? 'Error deleting form.', 'error');
            }
        } catch {
            this.notices.show('Network error.', 'error');
        }
    }

    private cancelFormEdit(): void {
        this.resetFormEditor(false);
    }

    private showEditor(): void {
        this.editorWrap?.classList.remove('is-hidden');
        this.hideList();
    }

    private hideEditor(): void {
        this.editorWrap?.classList.add('is-hidden');
        this.showList();
    }

    private showList(): void {
        const listWrap = this.builder?.querySelector<HTMLElement>('.bs-admin-form-builder__list');
        if (listWrap !== null && listWrap !== undefined) {
            listWrap.style.display = '';
        }
    }

    private hideList(): void {
        const listWrap = this.builder?.querySelector<HTMLElement>('.bs-admin-form-builder__list');
        if (listWrap !== null && listWrap !== undefined) {
            listWrap.style.display = 'none';
        }
    }

    private updateFormActionButtons(): void {
        const deleteBtn = document.getElementById('bs_contact_form_delete');
        const cancelBtn = document.getElementById('bs_contact_form_cancel');
        const shortcodeField = document.getElementById('bs_contact_form_shortcode_field');
        if (deleteBtn === null || cancelBtn === null) {
            return;
        }

        if (this.isNewForm) {
            deleteBtn.style.display = 'none';
            cancelBtn.style.display = '';
            cancelBtn.textContent = 'Cancel Add';
            if (shortcodeField !== null) {
                shortcodeField.style.display = 'none';
            }
        } else {
            deleteBtn.style.display = '';
            cancelBtn.style.display = 'none';
            if (shortcodeField !== null) {
                shortcodeField.style.display = '';
            }
        }
    }

    /* ── Helpers ── */

    private escapeAttr(value: string | number | null | undefined): string {
        if (value === null || value === undefined) {
            return '';
        }
        return String(value)
            .replaceAll('&', '&amp;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#39;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;');
    }

    private syncSettingsFlags(): void {
        if (this.section === null) {
            return;
        }
        this.userManagementEnabled = this.section.getAttribute('data-user-management-enabled') !== '0';
        this.emailEnabled = this.section.getAttribute('data-email-enabled') !== '0';
    }

    private isImageAttachment(attachment: Attachment): boolean {
        const type = (attachment.type ?? '').toLowerCase();
        if (type.startsWith('image/')) {
            return true;
        }
        const url = (attachment.url ?? '').toLowerCase().split('?')[0] ?? '';
        return /\.(png|jpe?g|gif|webp|bmp|svg)$/.test(url);
    }

    private getRestNonce(): string {
        return typeof wpApiSettings !== 'undefined' ? wpApiSettings.nonce : '';
    }
}
