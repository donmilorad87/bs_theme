/**
 * Admin SEO Priorities sub-panel (inside Sitemap tab).
 *
 * Paginated table for editing per-page sitemap priority and change frequency.
 * Changes are saved automatically (debounced 600 ms) — no Save button needed.
 */

import type { AjaxPayload, AjaxResult } from '@shared-types/admin-ajax.ts';

/** Maximum rows rendered per page. */
const MAX_PER_PAGE = 20;

/** Maximum pagination buttons shown. */
const MAX_PAGES = 20;

/** Maximum columns rendered in table head. */
const MAX_COLS = 6;

interface PriorityItem {
    readonly id: number | string;
    readonly title?: string;
    readonly url?: string;
    readonly post_type?: string;
    readonly priority?: string;
    readonly changefreq?: string;
}

interface PrioritiesData extends AjaxPayload {
    readonly items?: readonly PriorityItem[];
    readonly total_pages?: number;
}

interface OptionDef {
    readonly value: string;
    readonly label: string;
}

export default class Admin_Seo_Priorities {
    private readonly nonce: string;
    private readonly ajaxUrl: string;
    private currentPage = 1;
    private currentType = 'all';
    private searchQuery = '';
    private debounceTimer: ReturnType<typeof setTimeout> | null = null;
    private readonly rowTimers = new Map<string, ReturnType<typeof setTimeout>>();

    constructor(nonce: string, ajaxUrl: string) {
        this.nonce = nonce;
        this.ajaxUrl = ajaxUrl;

        this.bindEvents();
        void this.load(1);
    }

    public getCurrentPage(): number {
        return this.currentPage;
    }

    private bindEvents(): void {
        const typeFilter = document.getElementById('bs_seo_priorities_type_filter');
        if (typeFilter instanceof HTMLSelectElement) {
            typeFilter.addEventListener('change', () => {
                this.currentType = typeFilter.value;
                this.currentPage = 1;
                void this.load(1);
            });
        }

        const searchInput = document.getElementById('bs_seo_priorities_search');
        if (searchInput instanceof HTMLInputElement) {
            searchInput.addEventListener('input', () => {
                if (this.debounceTimer !== null) {
                    clearTimeout(this.debounceTimer);
                }
                this.debounceTimer = setTimeout(() => {
                    this.searchQuery = searchInput.value.trim();
                    this.currentPage = 1;
                    void this.load(1);
                }, 400);
            });
        }
    }

    private async load(page: number): Promise<void> {
        this.currentPage = page > 0 ? page : 1;

        const tableEl = document.getElementById('bs_seo_priorities_table');
        if (tableEl !== null) {
            tableEl.innerHTML = '<p class="bs-seo-priorities__loading">Loading\u2026</p>';
        }

        const formData = new FormData();
        formData.append('action', 'bs_admin_get_sitemap_priorities');
        formData.append('nonce', this.nonce);
        formData.append('page', String(this.currentPage));
        formData.append('post_type', this.currentType);
        formData.append('search', this.searchQuery);

        const result = await this.ajaxPostForm<PrioritiesData>(formData);

        if (!result.success) {
            if (tableEl !== null) {
                tableEl.innerHTML = '<p class="bs-seo-priorities__empty">Failed to load data.</p>';
            }
            return;
        }

        this.renderTable(result.data.items ?? []);
        this.renderPagination(result.data.total_pages ?? 1);
    }

    private renderTable(items: readonly PriorityItem[]): void {
        const container = document.getElementById('bs_seo_priorities_table');
        if (container === null) {
            return;
        }

        if (items.length === 0) {
            container.innerHTML = '<p class="bs-seo-priorities__empty">No pages found.</p>';
            return;
        }

        const table = document.createElement('table');
        table.className = 'bs-seo-priorities__data-table';

        const thead = document.createElement('thead');
        const headRow = document.createElement('tr');
        const cols = ['Title', 'Type', 'Priority', 'Change Freq', 'Status'];
        const colLen = Math.min(cols.length, MAX_COLS);

        for (let i = 0; i < colLen; i++) {
            const th = document.createElement('th');
            th.textContent = cols[i] ?? '';
            headRow.appendChild(th);
        }

        thead.appendChild(headRow);
        table.appendChild(thead);

        const tbody = document.createElement('tbody');
        const rowLen = Math.min(items.length, MAX_PER_PAGE);

        for (let i = 0; i < rowLen; i++) {
            const item = items[i];
            if (item === undefined) {
                continue;
            }

            const tr = document.createElement('tr');
            const idStr = String(item.id);
            tr.dataset.id = idStr;

            const tdTitle = document.createElement('td');
            tdTitle.className = 'bs-seo-priorities__title-cell';
            const link = document.createElement('a');
            link.href = item.url ?? '#';
            link.target = '_blank';
            link.rel = 'noopener';
            link.textContent = item.title ?? '(no title)';
            tdTitle.appendChild(link);
            tr.appendChild(tdTitle);

            const tdType = document.createElement('td');
            const badge = document.createElement('span');
            badge.className = 'bs-seo-priorities__type-badge';
            badge.textContent = item.post_type ?? '';
            tdType.appendChild(badge);
            tr.appendChild(tdType);

            const tdPriority = document.createElement('td');
            const selPriority = this.buildPrioritySelect(idStr, item.priority ?? '');
            tdPriority.appendChild(selPriority);
            tr.appendChild(tdPriority);

            const tdFreq = document.createElement('td');
            const selFreq = this.buildFreqSelect(idStr, item.changefreq ?? '');
            tdFreq.appendChild(selFreq);
            tr.appendChild(tdFreq);

            const tdStatus = document.createElement('td');
            tdStatus.className = 'bs-sitemap-item-status';
            tr.appendChild(tdStatus);

            selPriority.addEventListener('change', () => {
                this.scheduleRowSave(idStr, selPriority, selFreq, tdStatus);
            });
            selFreq.addEventListener('change', () => {
                this.scheduleRowSave(idStr, selPriority, selFreq, tdStatus);
            });

            tbody.appendChild(tr);
        }

        table.appendChild(tbody);
        container.innerHTML = '';
        container.appendChild(table);
    }

    private scheduleRowSave(
        id: string,
        selPriority: HTMLSelectElement,
        selFreq: HTMLSelectElement,
        statusTd: HTMLElement
    ): void {
        const existing = this.rowTimers.get(id);
        if (existing !== undefined) {
            clearTimeout(existing);
        }

        statusTd.textContent = 'Saving\u2026';
        statusTd.className = 'bs-sitemap-item-status bs-sitemap-item-status--saving';

        const timer = setTimeout(() => {
            void this.saveRow(id, selPriority.value, selFreq.value, statusTd);
        }, 600);

        this.rowTimers.set(id, timer);
    }

    private async saveRow(id: string, priority: string, changefreq: string, statusTd: HTMLElement): Promise<void> {
        const payload = { items: [{ id, priority, changefreq }] };

        const formData = new FormData();
        formData.append('action', 'bs_admin_save_sitemap_priorities');
        formData.append('nonce', this.nonce);
        formData.append('input', JSON.stringify(payload));

        const result = await this.ajaxPostForm(formData);

        this.rowTimers.delete(id);

        if (result.success) {
            statusTd.textContent = '\u2713 Saved';
            statusTd.className = 'bs-sitemap-item-status bs-sitemap-item-status--saved';
            setTimeout(() => {
                statusTd.textContent = '';
            }, 2500);
        } else {
            statusTd.textContent = '\u2717 Error';
            statusTd.className = 'bs-sitemap-item-status bs-sitemap-item-status--error';
        }
    }

    private buildPrioritySelect(id: string, current: string): HTMLSelectElement {
        const select = document.createElement('select');
        select.className = 'bs-seo-form__select bs-seo-priorities__select';
        select.dataset.id = id;
        select.dataset.field = 'priority';

        const options: readonly OptionDef[] = [
            { value: 'auto', label: 'Auto' },
            { value: '1.0', label: '1.0 \u2014 Highest' },
            { value: '0.9', label: '0.9' },
            { value: '0.8', label: '0.8 \u2014 High' },
            { value: '0.7', label: '0.7' },
            { value: '0.6', label: '0.6' },
            { value: '0.5', label: '0.5 \u2014 Normal' },
            { value: '0.4', label: '0.4' },
            { value: '0.3', label: '0.3' },
            { value: '0.2', label: '0.2' },
            { value: '0.1', label: '0.1 \u2014 Lowest' },
        ];

        this.appendOptions(select, options, current, 15);
        return select;
    }

    private buildFreqSelect(id: string, current: string): HTMLSelectElement {
        const select = document.createElement('select');
        select.className = 'bs-seo-form__select bs-seo-priorities__select';
        select.dataset.id = id;
        select.dataset.field = 'changefreq';

        const options: readonly OptionDef[] = [
            { value: 'auto', label: 'Auto' },
            { value: 'always', label: 'Always' },
            { value: 'hourly', label: 'Hourly' },
            { value: 'daily', label: 'Daily' },
            { value: 'weekly', label: 'Weekly' },
            { value: 'monthly', label: 'Monthly' },
            { value: 'yearly', label: 'Yearly' },
            { value: 'never', label: 'Never' },
        ];

        this.appendOptions(select, options, current, 10);
        return select;
    }

    private appendOptions(
        select: HTMLSelectElement,
        options: readonly OptionDef[],
        current: string,
        maxOpts: number
    ): void {
        const len = Math.min(options.length, maxOpts);
        for (let i = 0; i < len; i++) {
            const opt = options[i];
            if (opt === undefined) {
                continue;
            }
            const el = document.createElement('option');
            el.value = opt.value;
            el.textContent = opt.label;
            if (opt.value === current) {
                el.selected = true;
            }
            select.appendChild(el);
        }
    }

    private renderPagination(totalPages: number): void {
        const container = document.getElementById('bs_seo_priorities_pagination');
        if (container === null) {
            return;
        }

        container.innerHTML = '';

        if (totalPages <= 1) {
            return;
        }

        const len = Math.min(totalPages, MAX_PAGES);

        for (let i = 1; i <= len; i++) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'bs-seo-dashboard__page-btn';
            btn.textContent = String(i);

            if (i === this.currentPage) {
                btn.classList.add('bs-seo-dashboard__page-btn--active');
            }

            btn.addEventListener('click', () => {
                void this.load(i);
            });
            container.appendChild(btn);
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
