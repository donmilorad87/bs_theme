import AjaxClient from '@admin-shared/AjaxClient.ts';
import { bootstrapToast } from '@admin-shared/bootstrap-toast.ts';
import type Toast from '@admin-shared/Toast.ts';

import CdnPanel from './CdnPanel.ts';

/* The settings toggles are saved by assets/backend/js/admin-extra.js.
 * This bundle owns the object-cache backend form on the first tab. */

function initCacheBackend(toast: Toast): void {
    const section = document.querySelector<HTMLElement>('.bs-optimization-section');
    const form = document.querySelector<HTMLFormElement>('#bs_cache_backend_form');
    if (section === null || form === null) {
        return;
    }
    const client = new AjaxClient(section.dataset.ajaxUrl ?? '', section.dataset.cacheNonce ?? '');

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const mode = new FormData(form).get('bs_cache_backend');
        if (typeof mode !== 'string' || mode === '') {
            return;
        }
        void client.postUrlEncoded('bs_admin_cache_save_backend', { mode }).then((result) => {
            if (!result.success) {
                toast.show(result.data?.message ?? 'Could not save the cache backend.', 'error');
                return;
            }
            /* The stats cards are server-rendered, so reload to show the new backend. */
            window.location.reload();
        });
    });

    form.querySelector<HTMLButtonElement>('[data-bs-cache-flush]')?.addEventListener('click', () => {
        void client.postUrlEncoded('bs_admin_cache_flush', { scope: 'all' }).then((result) => {
            toast.show(
                result.data?.message ?? (result.success ? 'Cache flushed.' : 'Could not flush the cache.'),
                result.success ? 'success' : 'error'
            );
        });
    });
}

function initCdn(toast: Toast): void {
    const section = document.querySelector<HTMLElement>('.bs-optimization-section');
    const root = document.querySelector<HTMLElement>('[data-bs-cdn]');
    if (section === null || root === null) {
        return;
    }
    new CdnPanel(root, new AjaxClient(section.dataset.ajaxUrl ?? '', root.dataset.nonce ?? ''), toast);
}

document.addEventListener('DOMContentLoaded', () => {
    const toast = bootstrapToast();
    initCacheBackend(toast);
    initCdn(toast);
});
