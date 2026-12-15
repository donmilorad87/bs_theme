/**
 * Admin Search settings management.
 *
 * Handles reindexing and page exclusion toggles.
 */

import { ajaxMessage, type AjaxPayload, type AjaxResult } from '@shared-types/admin-ajax.ts';

const MAX_PAGES = 2000;
const MAX_REINDEX_BATCHES = 100000;

interface SearchPage {
    readonly post_id: number | string;
    readonly post_type: string;
    readonly title: string;
    readonly excluded?: boolean | number | string;
}

interface ReindexData extends AjaxPayload {
    readonly after_id: number;
    readonly left: number;
}

interface SearchPagesData extends AjaxPayload {
    readonly pages?: readonly SearchPage[];
}

export default class Admin_Search {
    private readonly section: HTMLElement | null;
    private readonly nonce: string;
    private readonly ajaxUrl: string;
    private pages: readonly SearchPage[] = [];

    constructor() {
        this.section = document.querySelector<HTMLElement>('.bs-search-section');

        if (this.section === null) {
            this.nonce = '';
            this.ajaxUrl = '';
            return;
        }

        this.nonce = this.section.dataset.nonce ?? '';
        this.ajaxUrl = this.section.dataset.ajaxUrl ?? '';

        this.initReindex();
        this.initFilter();
        void this.loadPages();
    }

    public getPages(): readonly SearchPage[] {
        return this.pages;
    }

    private initReindex(): void {
        const btn = document.getElementById('bs_search_reindex');
        if (!(btn instanceof HTMLButtonElement)) {
            return;
        }

        btn.addEventListener('click', () => {
            void this.runReindex(btn);
        });
    }

    /** Rebuild in chunks; -1 starts a new rebuild or resumes an unfinished one. */
    private async runReindex(btn: HTMLButtonElement): Promise<void> {
        const statusEl = document.getElementById('bs_search_status');
        btn.disabled = true;
        btn.classList.add('bs-btn--loading');

        let afterId = -1;
        for (let batch = 0; batch < MAX_REINDEX_BATCHES; batch++) {
            const result = await this.postReindex(afterId);
            const message = ajaxMessage(result, result.success ? '' : 'Reindex failed.');
            if (statusEl !== null) {
                statusEl.textContent = message;
            }
            if (!result.success) {
                window.bsToast?.show(message, 'error');
                break;
            }
            if (result.data.left === 0 || result.data.after_id === afterId) {
                window.bsToast?.show(message, 'success');
                void this.loadPages();
                break;
            }
            afterId = result.data.after_id;
        }

        btn.disabled = false;
        btn.classList.remove('bs-btn--loading');
    }

    private async postReindex(afterId: number): Promise<AjaxResult<ReindexData>> {
        const formData = new FormData();
        formData.append('action', 'bs_admin_search_reindex');
        formData.append('nonce', this.nonce);
        formData.append('after_id', String(afterId));
        try {
            const response = await fetch(this.ajaxUrl, { method: 'POST', body: formData });
            return (await response.json()) as AjaxResult<ReindexData>;
        } catch {
            return {
                success: false,
                data: { message: 'Network error during reindex. Click "Reindex All" to resume.' },
            };
        }
    }

    private initFilter(): void {
        const filterInput = document.getElementById('bs_search_filter');
        if (!(filterInput instanceof HTMLInputElement)) {
            return;
        }

        filterInput.addEventListener('input', () => {
            const query = filterInput.value.toLowerCase().trim();
            const items = document.querySelectorAll<HTMLElement>('.bs-search-page-item');
            const len = Math.min(items.length, MAX_PAGES);

            for (let i = 0; i < len; i++) {
                const item = items[i];
                if (item === undefined) {
                    continue;
                }
                const title = item.dataset.title?.toLowerCase() ?? '';
                item.style.display = query === '' || title.includes(query) ? '' : 'none';
            }
        });
    }

    private async loadPages(): Promise<void> {
        const listEl = document.getElementById('bs_search_pages_list');
        if (listEl === null) {
            return;
        }

        listEl.innerHTML = '<p class="bs-search-loading">Loading...</p>';

        try {
            const formData = new FormData();
            formData.append('action', 'bs_admin_search_get_pages');
            formData.append('nonce', this.nonce);

            const response = await fetch(this.ajaxUrl, {
                method: 'POST',
                body: formData,
            });

            const result = (await response.json()) as AjaxResult<SearchPagesData>;

            if (!result.success) {
                listEl.innerHTML = `<p class="bs-search-empty">${ajaxMessage(result, 'Failed to load pages.')}</p>`;
                return;
            }

            const pages = result.data.pages ?? [];

            if (pages.length === 0) {
                listEl.innerHTML =
                    '<p class="bs-search-empty">No pages indexed yet. Click "Reindex All" to build the search index.</p>';
                return;
            }

            this.pages = pages;
            this.renderPageList(listEl, pages);
        } catch {
            listEl.innerHTML = '<p class="bs-search-empty">Network error loading pages.</p>';
        }
    }

    private renderPageList(container: HTMLElement, pages: readonly SearchPage[]): void {
        const len = Math.min(pages.length, MAX_PAGES);
        const fragment = document.createDocumentFragment();

        for (let i = 0; i < len; i++) {
            const page = pages[i];
            if (page === undefined) {
                continue;
            }

            const item = document.createElement('div');
            item.className = 'bs-search-page-item';
            item.dataset.title = page.title;

            const label = document.createElement('label');
            label.className = 'bs-search-page-label';

            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.className = 'bs-search-page-cb';
            checkbox.checked = page.excluded !== true && page.excluded !== 1 && page.excluded !== '1';
            checkbox.dataset.postId = String(page.post_id);

            checkbox.addEventListener('change', () => {
                void this.toggleExclusion(page.post_id, !checkbox.checked);
            });

            const titleSpan = document.createElement('span');
            titleSpan.className = 'bs-search-page-title';
            titleSpan.textContent = page.title;

            const typeSpan = document.createElement('span');
            typeSpan.className = 'bs-search-page-type';
            typeSpan.textContent = page.post_type;

            label.appendChild(checkbox);
            label.appendChild(titleSpan);
            label.appendChild(typeSpan);
            item.appendChild(label);
            fragment.appendChild(item);
        }

        container.innerHTML = '';
        container.appendChild(fragment);
    }

    private async toggleExclusion(postId: number | string, excluded: boolean): Promise<void> {
        try {
            const formData = new FormData();
            formData.append('action', 'bs_admin_search_toggle_exclusion');
            formData.append('nonce', this.nonce);
            formData.append('input', JSON.stringify({ post_id: postId, excluded }));

            const response = await fetch(this.ajaxUrl, {
                method: 'POST',
                body: formData,
            });

            const result = (await response.json()) as AjaxResult;

            if (result.success) {
                window.bsToast?.show(ajaxMessage(result, 'Updated.'), 'success');
            } else {
                window.bsToast?.show(ajaxMessage(result, 'Update failed.'), 'error');
            }
        } catch {
            window.bsToast?.show('Network error toggling exclusion.', 'error');
        }
    }
}
