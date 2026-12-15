/**
 * CdnPanel — Optimization → CDN tab.
 *
 * The provider radios act as sub-tabs. Saving a push provider starts
 * copying the media library to the bucket, a few files per request, so
 * a big library cannot hit the PHP time limit.
 */

import type AjaxClient from '@admin-shared/AjaxClient.ts';
import type Toast from '@admin-shared/Toast.ts';
import type { AjaxPayload } from '@shared-types/admin-ajax.ts';

interface SaveData extends AjaxPayload {
    message?: string;
    push?: boolean;
    remaining?: number;
}

interface SyncData extends AjaxPayload {
    message?: string;
    uploaded: number;
    skipped: number;
    failed: number;
    error: string;
    after_id: number;
    left: number;
}

const MAX_BATCHES = 100000;

export default class CdnPanel {
    private readonly form: HTMLFormElement;
    private readonly status: HTMLElement | null;
    private readonly syncButton: HTMLButtonElement | null;
    private syncing = false;

    constructor(
        root: HTMLElement,
        private readonly client: AjaxClient,
        private readonly toast: Toast
    ) {
        this.form = root.querySelector<HTMLFormElement>('[data-bs-cdn-form]') ?? document.createElement('form');
        this.status = root.querySelector<HTMLElement>('[data-bs-cdn-status]');
        this.syncButton = root.querySelector<HTMLButtonElement>('[data-bs-cdn-sync]');

        this.form.addEventListener('change', (event) => {
            if (event.target instanceof HTMLInputElement && event.target.name === 'bs_cdn_provider') {
                this.showPanel(event.target.value);
            }
        });
        this.form.addEventListener('submit', (event) => {
            event.preventDefault();
            void this.save();
        });
        root.querySelector('[data-bs-cdn-test]')?.addEventListener('click', () => void this.test());
        this.syncButton?.addEventListener('click', () => void this.sync());
    }

    private provider(): string {
        const value = new FormData(this.form).get('bs_cdn_provider');
        return typeof value === 'string' ? value : 'off';
    }

    private showPanel(provider: string): void {
        this.form.querySelectorAll<HTMLElement>('[data-bs-cdn-panel]').forEach((panel) => {
            panel.hidden = panel.dataset.bsCdnPanel !== provider;
        });
    }

    private fields(): Record<string, string> {
        const out: Record<string, string> = {};
        const panel = this.form.querySelector<HTMLElement>(`[data-bs-cdn-panel="${this.provider()}"]`);
        panel?.querySelectorAll<HTMLInputElement>('[data-bs-cdn-field]').forEach((input) => {
            out[input.dataset.bsCdnField ?? ''] = input.value;
        });
        return out;
    }

    private async save(): Promise<boolean> {
        const input = JSON.stringify({ provider: this.provider(), fields: this.fields() });
        const result = await this.client.postUrlEncoded<SaveData>('bs_admin_cdn_save', { input });
        const data = result.success ? result.data : undefined;
        const message = result.data?.message;
        this.toast.show(
            typeof message === 'string' ? message : 'Could not save the CDN settings.',
            result.success ? 'success' : 'error'
        );
        if (this.syncButton !== null) {
            this.syncButton.disabled = !(result.success && data?.push === true);
        }
        if (result.success && data?.push === true && (data.remaining ?? 0) > 0) {
            void this.sync();
        } else if (result.success && this.status !== null) {
            this.status.textContent = '';
        }
        return result.success;
    }

    private async test(): Promise<void> {
        /* Test what is on screen, not what was saved last week. */
        if (!(await this.save())) {
            return;
        }
        const result = await this.client.postUrlEncoded('bs_admin_cdn_test', {});
        this.toast.show(result.data?.message ?? 'Connection test failed.', result.success ? 'success' : 'error');
    }

    private async sync(): Promise<void> {
        if (this.syncing) {
            return;
        }
        this.syncing = true;
        let afterId = 0;
        let done = 0;
        let failed = 0;
        let lastError = '';

        for (let batch = 0; batch < MAX_BATCHES; batch++) {
            const result = await this.client.postUrlEncoded<SyncData>('bs_admin_cdn_sync', {
                after_id: String(afterId),
            });
            if (!result.success) {
                lastError = result.data?.message ?? 'The copy stopped: the server did not answer.';
                failed++;
                break;
            }
            const data = result.data;
            done += data.uploaded + data.skipped;
            failed += data.failed;
            lastError = data.error !== '' ? data.error : lastError;
            this.setStatus(`Copying media… ${String(done)} files done, ${String(data.left)} media items to go.`);
            if (data.after_id === afterId || data.left === 0) {
                break;
            }
            afterId = data.after_id;
        }

        this.syncing = false;
        if (failed > 0) {
            this.setStatus(`Copy finished with ${String(failed)} problem(s): ${lastError} Run it again to retry.`);
            this.toast.show('Some media files could not be copied.', 'error');
            return;
        }
        this.setStatus(`All media files are in the bucket (${String(done)} files checked).`);
        this.toast.show('Media library copied to the bucket.', 'success');
    }

    private setStatus(text: string): void {
        if (this.status !== null) {
            this.status.textContent = text;
        }
    }
}
