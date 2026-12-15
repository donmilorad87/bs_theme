/**
 * ContactForm — handles contact form submission via REST API.
 *
 * Supports multiple dynamic forms on the same page with conditional logic,
 * captcha, and file uploads.
 */

const EMAIL_REGEX = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const MAX_FORMS = 20;

interface ConditionRule {
    readonly field?: string;
    readonly operator?: string;
    readonly value?: string;
}

interface ConditionConfig {
    readonly enabled?: boolean;
    readonly relation?: 'all' | 'any';
    readonly rules?: readonly ConditionRule[];
}

interface ConditionEntry {
    readonly element: HTMLElement;
    readonly config: ConditionConfig;
}

interface FilePreviewEntry {
    readonly preview: HTMLElement;
    readonly clearPreview: () => void;
}

interface ContactResponse {
    readonly success: boolean;
    readonly message?: string;
    readonly data?: {
        readonly token?: string;
        readonly image?: string;
    };
}

export default class ContactForm {
    private readonly instances: ContactFormInstance[] = [];

    constructor() {
        const forms = document.querySelectorAll<HTMLElement>('.bs-cf');
        if (forms.length === 0) {
            return;
        }

        const len = Math.min(forms.length, MAX_FORMS);
        for (let i = 0; i < len; i++) {
            const form = forms[i];
            if (form !== undefined) {
                this.instances.push(new ContactFormInstance(form));
            }
        }
    }
}

class ContactFormInstance {
    private readonly form: HTMLElement;
    private readonly restUrl: string;
    private readonly nonce: string;
    private readonly formId: string;
    private readonly captchaEnabled: boolean;
    private readonly uploadsEnabled: boolean;
    private submitting = false;
    private readonly conditionFields: ConditionEntry[] = [];
    private readonly filePreviews: FilePreviewEntry[] = [];

    private captchaCanvas: HTMLImageElement | null = null;
    private captchaInput: HTMLInputElement | null = null;
    private captchaToken: HTMLInputElement | null = null;
    private captchaRefresh: HTMLElement | null = null;

    constructor(form: HTMLElement) {
        this.form = form;
        this.restUrl = form.getAttribute('data-rest-url') ?? '';
        this.nonce = form.getAttribute('data-nonce') ?? '';
        this.formId = form.getAttribute('data-form-id') ?? '';
        this.captchaEnabled = form.getAttribute('data-captcha-enabled') === '1';
        this.uploadsEnabled = form.getAttribute('data-uploads-enabled') === '1';

        this.bindSubmit();
        this.initConditionalLogic();
        this.initUploads();
        this.initFilePreviews();
        if (this.captchaEnabled) {
            this.initCaptcha();
        }
    }

    private bindSubmit(): void {
        this.form.addEventListener('submit', (e) => {
            e.preventDefault();
            void this.handleSubmit();
        });
    }

    private initUploads(): void {
        if (this.uploadsEnabled) {
            return;
        }
        const fileFields = this.form.querySelectorAll<HTMLElement>('.bs-cf-f[data-field-type="file"]');
        for (const field of fileFields) {
            field.dataset.forceHidden = '1';
            this.setFieldVisibility(field, false);
        }
    }

    private initFilePreviews(): void {
        const fileFields = this.form.querySelectorAll<HTMLElement>('.bs-cf-f[data-field-type="file"]');
        for (const field of fileFields) {
            const input = field.querySelector<HTMLInputElement>('input[type="file"]');
            const preview = field.querySelector<HTMLElement>('.bs-cf-fp');
            if (input === null || preview === null) {
                continue;
            }
            this.wireFilePreview(field, input, preview);
        }

        if (this.filePreviews.length > 0) {
            this.form.addEventListener('reset', () => {
                this.clearFilePreviews();
            });
        }
    }

    private wireFilePreview(field: HTMLElement, input: HTMLInputElement, preview: HTMLElement): void {
        const image = preview.querySelector<HTMLImageElement>('.bs-cf-fp-img');
        const video = preview.querySelector<HTMLVideoElement>('.bs-cf-fp-vid');
        const nameEl = preview.querySelector<HTMLElement>('.bs-cf-fp-nm');
        const placeholder = preview.querySelector<HTMLElement>('.bs-cf-fp-ph');

        const hide = (el: HTMLElement | null): void => {
            el?.classList.add('bs-dn');
        };
        const show = (el: HTMLElement | null): void => {
            el?.classList.remove('bs-dn');
        };

        const clearPreview = (): void => {
            if (preview.dataset.objectUrl !== undefined && preview.dataset.objectUrl !== '') {
                URL.revokeObjectURL(preview.dataset.objectUrl);
                delete preview.dataset.objectUrl;
            }
            preview.classList.remove('is-active');
            if (image !== null) {
                image.removeAttribute('src');
                hide(image);
                image.onerror = null;
            }
            if (video !== null) {
                try {
                    video.pause();
                } catch {
                    /* ignore */
                }
                video.removeAttribute('src');
                video.load();
                hide(video);
            }
            if (nameEl !== null) {
                nameEl.textContent = '';
                hide(nameEl);
            }
            if (placeholder !== null) {
                placeholder.textContent = 'Preview will appear here.';
                show(placeholder);
            }
        };

        clearPreview();

        input.addEventListener('change', () => {
            const file = input.files?.[0];
            if (file === undefined) {
                clearPreview();
                return;
            }

            const acceptRaw = input.getAttribute('accept') ?? field.getAttribute('data-accept') ?? '';
            const allowedTokens = this.getAcceptTokens(acceptRaw);
            if (!this.isFileAllowed(file, allowedTokens)) {
                this.showMessage('error', `File type not allowed. ${this.formatAllowedTypes(acceptRaw)}`);
                input.value = '';
                clearPreview();
                return;
            }

            preview.classList.add('is-active');
            hide(placeholder);

            if (nameEl !== null) {
                nameEl.textContent = file.name;
                show(nameEl);
            }

            this.renderFilePreview(file, preview, image, video, placeholder, show, hide);
        });

        this.filePreviews.push({ preview, clearPreview });
    }

    private renderFilePreview(
        file: File,
        preview: HTMLElement,
        image: HTMLImageElement | null,
        video: HTMLVideoElement | null,
        placeholder: HTMLElement | null,
        show: (el: HTMLElement | null) => void,
        hide: (el: HTMLElement | null) => void
    ): void {
        const type = file.type.toLowerCase();
        const nameLower = file.name.toLowerCase();
        const ext = nameLower.includes('.') ? (nameLower.split('.').pop() ?? '') : '';
        const imageExts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'];
        const videoExts = ['mp4', 'webm', 'ogg', 'mov', 'm4v'];
        const isImage = type.startsWith('image/') || (type === '' && imageExts.includes(ext));
        const isVideo = type.startsWith('video/') || (type === '' && videoExts.includes(ext));
        const isPdf = type === 'application/pdf' || ext === 'pdf';

        if (preview.dataset.objectUrl !== undefined && preview.dataset.objectUrl !== '') {
            URL.revokeObjectURL(preview.dataset.objectUrl);
            delete preview.dataset.objectUrl;
        }

        let objectUrl = '';
        try {
            objectUrl = URL.createObjectURL(file);
            preview.dataset.objectUrl = objectUrl;
        } catch {
            objectUrl = '';
        }

        if (isPdf) {
            if (image !== null) {
                image.removeAttribute('src');
                hide(image);
            }
            if (video !== null) {
                try {
                    video.pause();
                } catch {
                    /* ignore */
                }
                video.removeAttribute('src');
                video.load();
                hide(video);
            }
            if (placeholder !== null) {
                placeholder.textContent = 'Preview not available for this file type.';
                show(placeholder);
            }
            return;
        }

        if (isImage && image !== null && objectUrl !== '') {
            image.onerror = (): void => {
                hide(image);
                if (placeholder !== null) {
                    placeholder.textContent = 'Preview not available for this file type.';
                    show(placeholder);
                }
            };
            image.src = objectUrl;
            show(image);
            if (video !== null) {
                video.removeAttribute('src');
                video.load();
                hide(video);
            }
            return;
        }

        if (isVideo && video !== null && objectUrl !== '') {
            try {
                video.src = objectUrl;
                video.load();
                show(video);
            } catch {
                video.removeAttribute('src');
                video.load();
                hide(video);
            }
            if (image !== null) {
                image.removeAttribute('src');
                hide(image);
            }
            return;
        }

        if (image !== null && objectUrl !== '') {
            image.onerror = (): void => {
                hide(image);
                if (placeholder !== null) {
                    placeholder.textContent = 'Preview not available for this file type.';
                    show(placeholder);
                }
            };
            image.src = objectUrl;
            show(image);
            if (video !== null) {
                video.removeAttribute('src');
                video.load();
                hide(video);
            }
            return;
        }

        if (placeholder !== null) {
            placeholder.textContent = 'Preview not available for this file type.';
            show(placeholder);
        }
    }

    private clearFilePreviews(): void {
        for (const entry of this.filePreviews) {
            entry.clearPreview();
        }
    }

    private initConditionalLogic(): void {
        const fields = this.form.querySelectorAll<HTMLElement>('.bs-cf-f[data-conditions]');
        for (const field of fields) {
            const raw = field.getAttribute('data-conditions');
            if (raw === null) {
                continue;
            }
            try {
                const config = JSON.parse(raw) as ConditionConfig;
                if (Array.isArray(config.rules)) {
                    this.conditionFields.push({ element: field, config });
                }
            } catch {
                /* ignore */
            }
        }

        if (this.conditionFields.length > 0) {
            this.applyConditions();
            this.form.addEventListener('input', () => {
                this.applyConditions();
            });
            this.form.addEventListener('change', () => {
                this.applyConditions();
            });
        }
    }

    private applyConditions(): void {
        for (const entry of this.conditionFields) {
            const { element: field, config } = entry;

            if (field.dataset.forceHidden === '1') {
                this.setFieldVisibility(field, false);
                continue;
            }
            if (config.enabled !== true) {
                this.setFieldVisibility(field, true);
                continue;
            }
            const rules = config.rules ?? [];
            if (rules.length === 0) {
                this.setFieldVisibility(field, true);
                continue;
            }

            const relation = config.relation === 'any' ? 'any' : 'all';
            let pass = relation === 'all';

            for (const rule of rules) {
                const result = this.evaluateRule(rule);
                if (relation === 'all' && !result) {
                    pass = false;
                    break;
                }
                if (relation === 'any' && result) {
                    pass = true;
                    break;
                }
                if (relation === 'any') {
                    pass = false;
                }
            }

            this.setFieldVisibility(field, pass);
        }
    }

    private evaluateRule(rule: ConditionRule): boolean {
        if (rule.field === undefined || rule.field === '') {
            return true;
        }

        const value = this.getFieldValue(rule.field);
        const operator = rule.operator ?? 'equals';
        const target = rule.value ?? '';

        if (operator === 'checked') {
            return this.isCheckedValue(value);
        }
        if (operator === 'not_checked') {
            return !this.isCheckedValue(value);
        }

        if (typeof value !== 'string') {
            if (operator === 'contains') {
                return value.includes(target);
            }
            if (operator === 'equals') {
                return value.length === 1 && value[0] === target;
            }
            if (operator === 'not_equals') {
                return value.length === 0 || value[0] !== target;
            }
            return false;
        }

        const stringValue: string = value;

        if (operator === 'equals') {
            return stringValue === target;
        }
        if (operator === 'not_equals') {
            return stringValue !== target;
        }
        if (operator === 'contains') {
            return stringValue.includes(target);
        }
        if (operator === 'greater') {
            return parseFloat(stringValue) > parseFloat(target);
        }
        if (operator === 'less') {
            return parseFloat(stringValue) < parseFloat(target);
        }

        return true;
    }

    private isCheckedValue(value: string | readonly string[]): boolean {
        if (Array.isArray(value)) {
            return value.length > 0;
        }
        return value !== '';
    }

    private setFieldVisibility(field: HTMLElement, visible: boolean): void {
        field.classList.toggle('is-hidden', !visible);
        field.classList.toggle('bs-dn', !visible);
        field.setAttribute('aria-hidden', visible ? 'false' : 'true');

        const inputs = field.querySelectorAll<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>(
            'input, select, textarea'
        );
        for (const input of inputs) {
            if (!visible) {
                if (input.required) {
                    input.dataset.wasRequired = '1';
                }
                input.required = false;
                input.disabled = true;
            } else {
                if (input.dataset.wasRequired === '1') {
                    input.required = true;
                }
                input.disabled = false;
                delete input.dataset.wasRequired;
            }
        }
    }

    private getFieldValue(name: string): string | readonly string[] {
        if (name === '') {
            return '';
        }

        const selector = `[name="${this.escapeSelector(name)}"]`;
        const selectorArray = `[name="${this.escapeSelector(name)}[]"]`;
        let inputs = this.form.querySelectorAll<HTMLInputElement>(selector);
        if (inputs.length === 0) {
            inputs = this.form.querySelectorAll<HTMLInputElement>(selectorArray);
        }
        if (inputs.length === 0) {
            return '';
        }

        const first = inputs[0];
        if (first === undefined) {
            return '';
        }
        const type = first.type;

        if (type === 'checkbox') {
            if (inputs.length > 1) {
                const values: string[] = [];
                for (const input of inputs) {
                    if (input.checked) {
                        values.push(input.value !== '' ? input.value : '1');
                    }
                }
                return values;
            }
            if (first.checked) {
                return first.value !== '' ? first.value : '1';
            }
            return '';
        }

        if (type === 'radio') {
            for (const input of inputs) {
                if (input.checked) {
                    return input.value;
                }
            }
            return '';
        }

        return first.value;
    }

    private escapeSelector(value: string): string {
        return CSS.escape(value);
    }

    private initCaptcha(): void {
        this.captchaCanvas = this.form.querySelector<HTMLImageElement>('.bs-cf-cap-can');
        this.captchaInput = this.form.querySelector<HTMLInputElement>('input[name="captcha_value"]');
        this.captchaToken = this.form.querySelector<HTMLInputElement>('input[name="captcha_token"]');
        this.captchaRefresh = this.form.querySelector<HTMLElement>('.bs-cf-cap-ref');

        if (this.captchaCanvas === null || this.captchaInput === null || this.captchaToken === null) {
            return;
        }

        this.captchaRefresh?.addEventListener('click', () => {
            void this.refreshCaptcha();
        });

        void this.refreshCaptcha();
    }

    private async refreshCaptcha(): Promise<void> {
        if (this.captchaCanvas === null || this.captchaToken === null) {
            return;
        }

        try {
            const response = await fetch(`${this.restUrl}/contact/captcha`, {
                method: 'GET',
                headers: { 'X-WP-Nonce': this.nonce },
                credentials: 'same-origin',
            });
            const data = (await response.json()) as ContactResponse;
            if (data.success && data.data !== undefined) {
                this.captchaToken.value = data.data.token ?? '';
                this.captchaCanvas.src = data.data.image ?? '';
            }
        } catch {
            /* ignore */
        }
    }

    private async handleSubmit(): Promise<void> {
        if (this.submitting) {
            return;
        }

        this.applyConditions();

        const errors = this.validate();
        if (errors.length > 0 && errors[0] !== undefined) {
            this.showMessage('error', errors[0]);
            return;
        }

        this.submitting = true;
        this.setLoading(true);
        this.clearMessages();

        try {
            const formData = new FormData(this.form as HTMLFormElement);
            if (this.formId !== '') {
                formData.set('form_id', this.formId);
            }

            const response = await fetch(`${this.restUrl}/contact/submit`, {
                method: 'POST',
                headers: { 'X-WP-Nonce': this.nonce },
                credentials: 'same-origin',
                body: formData,
            });

            const data = (await response.json()) as ContactResponse;

            this.setLoading(false);
            this.submitting = false;

            if (response.status === 429) {
                this.showMessage('error', data.message ?? 'Too many submissions. Please try again later.');
                return;
            }

            if (data.success) {
                this.showMessage('success', data.message ?? 'Message sent successfully.');
                if (this.form instanceof HTMLFormElement) {
                    this.form.reset();
                }
                this.clearFilePreviews();
                this.applyConditions();
                if (this.captchaEnabled) {
                    void this.refreshCaptcha();
                }
            } else {
                this.showMessage('error', data.message ?? 'Failed to send message.');
                if (this.captchaEnabled) {
                    void this.refreshCaptcha();
                }
            }
        } catch {
            this.setLoading(false);
            this.submitting = false;
            this.showMessage('error', 'A network error occurred. Please try again.');
        }
    }

    private validate(): readonly string[] {
        const errors: string[] = [];
        const fields = this.form.querySelectorAll<HTMLElement>('.bs-cf-f');

        for (const field of fields) {
            if (field.classList.contains('is-hidden') || field.getAttribute('aria-hidden') === 'true') {
                continue;
            }

            const required = field.dataset.required === '1';
            if (!required) {
                continue;
            }

            const type = field.dataset.fieldType ?? '';
            const name = field.dataset.fieldName ?? '';

            if (type === 'file') {
                const input = field.querySelector<HTMLInputElement>('input[type="file"]');
                const file = input?.files?.[0];
                if (file === undefined) {
                    errors.push('Please upload the required file.');
                } else {
                    const acceptRaw = input?.getAttribute('accept') ?? field.getAttribute('data-accept') ?? '';
                    const allowedTokens = this.getAcceptTokens(acceptRaw);
                    if (!this.isFileAllowed(file, allowedTokens)) {
                        errors.push(`File type not allowed. ${this.formatAllowedTypes(acceptRaw)}`);
                    }
                }
                continue;
            }

            const value = this.getFieldValue(name);
            if (type === 'checkbox_group') {
                if (!Array.isArray(value) || value.length === 0) {
                    errors.push('Please fill in all required fields.');
                }
                continue;
            }

            if (type === 'checkbox') {
                if (value === '' || (Array.isArray(value) && value.length === 0)) {
                    errors.push('Please fill in all required fields.');
                }
                continue;
            }

            const str: string = typeof value === 'string' ? value : value.join('');
            const trimmed = str.trim();
            if (trimmed === '') {
                errors.push('Please fill in all required fields.');
                continue;
            }

            if (type === 'email' && !EMAIL_REGEX.test(trimmed)) {
                errors.push('Please enter a valid email address.');
            }
        }

        if (this.captchaEnabled && this.captchaInput !== null) {
            if (this.captchaInput.value.trim() === '') {
                errors.push('Please enter the captcha code.');
            }
        }

        return errors;
    }

    private getAcceptTokens(acceptRaw: string): readonly string[] {
        const accept = acceptRaw.trim();
        if (accept === '') {
            return ['image/jpeg', 'image/png', 'image/gif', 'image/webp', '.jpg', '.jpeg', '.png', '.gif', '.webp'];
        }
        return accept
            .split(',')
            .map((token) => token.trim().toLowerCase())
            .filter((token) => token.length > 0);
    }

    private isFileAllowed(file: File, acceptTokens: readonly string[]): boolean {
        const type = file.type.toLowerCase();
        const name = file.name.toLowerCase();
        const ext = name.includes('.') ? (name.split('.').pop() ?? '') : '';

        for (const raw of acceptTokens) {
            let token = raw;
            if (token === '') {
                continue;
            }
            if (token === '*' || token === '*/*') {
                return true;
            }
            if (token.endsWith('/*')) {
                const prefix = token.slice(0, -1);
                if (type !== '' && type.startsWith(prefix)) {
                    return true;
                }
                continue;
            }
            if (token.includes('/')) {
                if (type !== '' && type === token) {
                    return true;
                }
                continue;
            }
            if (token.startsWith('.')) {
                token = token.slice(1);
            }
            if (ext !== '' && token === ext) {
                return true;
            }
        }

        return false;
    }

    private formatAllowedTypes(acceptRaw: string): string {
        const raw = acceptRaw.trim();
        if (raw === '') {
            return 'Allowed: JPG, JPEG, PNG, GIF, WEBP.';
        }
        const tokens = raw
            .split(',')
            .map((token) => token.trim())
            .filter((token) => token.length > 0);
        if (tokens.length === 0) {
            return 'Allowed: JPG, JPEG, PNG, GIF, WEBP.';
        }
        return `Allowed: ${tokens.join(', ')}.`;
    }

    private showMessage(type: 'error' | 'success', text: string): void {
        const container = this.form.querySelector<HTMLElement>('.bs-cf-msgs');
        if (container === null) {
            return;
        }

        container.innerHTML = '';

        const msg = document.createElement('div');
        const typeClass = type === 'error' ? 'bs-cf-msg-e' : 'bs-cf-msg-s';
        msg.className = `bs-cf-msg bs-fs14 ${typeClass}`;
        msg.textContent = text;
        container.appendChild(msg);
    }

    private clearMessages(): void {
        const container = this.form.querySelector<HTMLElement>('.bs-cf-msgs');
        if (container !== null) {
            container.innerHTML = '';
        }
    }

    private setLoading(loading: boolean): void {
        const btn = this.form.querySelector<HTMLButtonElement>('.bs-cf-sub');
        if (btn === null) {
            return;
        }

        btn.disabled = loading;

        if (loading) {
            btn.classList.add('bs-cf-sub-l');
        } else {
            btn.classList.remove('bs-cf-sub-l');
        }
    }
}
