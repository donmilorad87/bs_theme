/**
 * EngineForm — Search → "Search Engine" card.
 *
 * MySQL or Elasticsearch, the Elasticsearch connection, "Test connection".
 * Passwords and API keys are never sent back by the server: an empty field
 * keeps the saved value.
 */

import type AjaxClient from '@admin-shared/AjaxClient.ts';
import type Toast from '@admin-shared/Toast.ts';

export default class EngineForm {
    private readonly esFields: HTMLElement | null;
    private readonly testButton: HTMLButtonElement | null;
    private readonly status: HTMLElement | null;

    constructor(
        private readonly form: HTMLFormElement,
        private readonly client: AjaxClient,
        private readonly toast: Toast
    ) {
        this.esFields = form.querySelector<HTMLElement>('[data-bs-engine-es]');
        this.testButton = form.querySelector<HTMLButtonElement>('[data-bs-engine-test]');
        this.status = form.querySelector<HTMLElement>('[data-bs-engine-status]');

        form.querySelector('[data-bs-engine-field="engine"]')?.addEventListener('change', () => {
            this.toggleElasticsearch();
        });
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            void this.send('bs_admin_search_save_engine', this.values());
        });
        this.testButton?.addEventListener('click', () => void this.send('bs_admin_search_test_engine', null));
    }

    private engine(): string {
        const select = this.form.querySelector<HTMLSelectElement>('[data-bs-engine-field="engine"]');
        return select?.value ?? 'mysql';
    }

    private toggleElasticsearch(): void {
        const elasticsearch = this.engine() === 'elasticsearch';
        if (this.esFields !== null) {
            this.esFields.hidden = !elasticsearch;
        }
        if (this.testButton !== null) {
            this.testButton.hidden = !elasticsearch;
        }
    }

    private values(): string {
        const out: Record<string, string | boolean> = {};
        this.form.querySelectorAll<HTMLInputElement | HTMLSelectElement>('[data-bs-engine-field]').forEach((field) => {
            const name = field.dataset.bsEngineField ?? '';
            out[name] = field instanceof HTMLInputElement && field.type === 'checkbox' ? field.checked : field.value;
        });
        return JSON.stringify(out);
    }

    private async send(action: string, input: string | null): Promise<void> {
        const result = await this.client.post(action, input);
        const message = typeof result.data?.message === 'string' ? result.data.message : 'The server did not answer.';
        this.toast.show(message, result.success ? 'success' : 'error');
        if (this.status !== null) {
            this.status.textContent = message;
        }
        if (input !== null && result.success) {
            /* Secrets were saved: show the "saved" placeholders, never the values. */
            this.form.querySelectorAll<HTMLInputElement>('input[type="password"]').forEach((field) => {
                field.value = '';
            });
        }
    }
}
