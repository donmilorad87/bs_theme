/**
 * PrivacyRequest — the public privacy request form ([bs_privacy_request]):
 * posts the request (no nonce: the page may be statically cached; the
 * emailed confirmation link proves the address) and shows the outcome of
 * that link when the page is opened with ?bs_request=verified|invalid.
 */

interface RequestAnswer {
    success?: boolean;
    message?: string;
}

const FIELDS = ['type', 'email', 'name', 'details'] as const;

export default class PrivacyRequest {
    private readonly form: HTMLFormElement | null;

    constructor() {
        this.form = document.querySelector<HTMLFormElement>('form[data-bs-privacy-request]');
        if (this.form === null) {
            return;
        }
        const outcome = new URLSearchParams(location.search).get('bs_request');
        if (outcome === 'verified' || outcome === 'invalid') {
            this.show(this.form.dataset[outcome === 'verified' ? 'bsVerified' : 'bsInvalid'] ?? '');
        }
        this.form.addEventListener('submit', (event) => {
            event.preventDefault();
            void this.send();
        });
    }

    private async send(): Promise<void> {
        const form = this.form;
        if (form === null) {
            return;
        }
        if (!form.reportValidity()) {
            return;
        }
        const button = form.querySelector<HTMLButtonElement>('button[type="submit"]');
        const body: Record<string, string> = {};
        for (const field of FIELDS) {
            body[field] = form.querySelector<HTMLInputElement>(`[name="${field}"]`)?.value.trim() ?? '';
        }
        if (button) {
            button.disabled = true;
        }
        try {
            const response = await fetch(form.dataset.bsRest ?? '', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify(body),
            });
            const answer = (await response.json()) as RequestAnswer;
            this.show(answer.message ?? form.dataset.bsFail ?? '');
            if (answer.success === true) {
                form.reset();
            }
        } catch (error) {
            console.error('Privacy request could not be sent.', error);
            this.show(form.dataset.bsFail ?? '');
        } finally {
            if (button) {
                button.disabled = false;
            }
        }
    }

    private show(text: string): void {
        const target = this.form?.querySelector<HTMLElement>('[data-bs-gr-msg]');
        if (target) {
            target.textContent = text;
        }
    }
}
