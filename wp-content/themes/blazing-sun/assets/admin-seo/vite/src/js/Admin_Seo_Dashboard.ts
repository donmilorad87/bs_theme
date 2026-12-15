/**
 * Admin SEO Dashboard sub-tab.
 *
 * Renders overview cards and a paginated table of all pages/posts
 * with their SEO scores and meta status.
 */

import { ajaxMessage, type AjaxPayload, type AjaxResult } from '@shared-types/admin-ajax.ts';

/** Maximum rows per page. */
const MAX_PER_PAGE = 30;

/** Maximum card count. */
const MAX_CARDS = 10;

interface DashboardCards {
    readonly total_pages?: number;
    readonly scored_above_70?: number;
    readonly missing_meta?: number;
    readonly noindex?: number;
    readonly [key: string]: number | undefined;
}

interface DashboardItem {
    readonly title?: string;
    readonly edit_url?: string;
    readonly post_type?: string;
    readonly score?: number | string;
    readonly meta_title?: string;
    readonly meta_description?: string;
    readonly focus_keyword?: string;
    readonly robots?: string;
}

interface DashboardData extends AjaxPayload {
    readonly cards?: DashboardCards;
    readonly items?: readonly DashboardItem[];
    readonly total_pages?: number;
}

interface CardDefinition {
    readonly key: keyof DashboardCards;
    readonly label: string;
    readonly icon: string;
}

export default class Admin_Seo_Dashboard {
    private readonly nonce: string;
    private readonly ajaxUrl: string;
    private currentPage = 1;
    private currentType = 'all';
    private currentLang = '';
    private searchQuery = '';
    private debounceTimer: ReturnType<typeof setTimeout> | null = null;

    constructor(nonce: string, ajaxUrl: string) {
        this.nonce = nonce;
        this.ajaxUrl = ajaxUrl;

        this.bindEvents();

        const langFilterInit = document.getElementById('bs_seo_dashboard_lang_filter');
        if (langFilterInit instanceof HTMLSelectElement) {
            this.currentLang = langFilterInit.value;
        }

        void this.load(1);
    }

    public getCurrentPage(): number {
        return this.currentPage;
    }

    private bindEvents(): void {
        const typeFilter = document.getElementById('bs_seo_dashboard_type_filter');
        if (typeFilter instanceof HTMLSelectElement) {
            typeFilter.addEventListener('change', () => {
                this.currentType = typeFilter.value;
                this.currentPage = 1;
                void this.load(1);
            });
        }

        const langFilter = document.getElementById('bs_seo_dashboard_lang_filter');
        if (langFilter instanceof HTMLSelectElement) {
            langFilter.addEventListener('change', () => {
                this.currentLang = langFilter.value;
                this.currentPage = 1;
                void this.load(1);
            });
        }

        const searchInput = document.getElementById('bs_seo_dashboard_search');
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

        document.getElementById('bs_seo_bulk_analyze')?.addEventListener('click', () => {
            void this.bulkAnalyze();
        });

        document.getElementById('bs_seo_ping_engines')?.addEventListener('click', () => {
            void this.pingEngines();
        });
    }

    private async load(page: number): Promise<void> {
        this.currentPage = page > 0 ? page : 1;

        const formData = new FormData();
        formData.append('action', 'bs_admin_get_seo_dashboard');
        formData.append('nonce', this.nonce);
        formData.append('page', String(this.currentPage));
        formData.append('post_type', this.currentType);
        formData.append('lang', this.currentLang);
        formData.append('search', this.searchQuery);

        const result = await this.ajaxPostForm<DashboardData>(formData);

        if (!result.success) {
            return;
        }

        this.renderCards(result.data.cards ?? {});
        this.renderTable(result.data.items ?? []);
        this.renderPagination(result.data.total_pages ?? 1);
    }

    private renderCards(cards: DashboardCards): void {
        const container = document.getElementById('bs_seo_dashboard_cards');
        if (container === null) {
            return;
        }

        container.innerHTML = '';

        const cardDefs: readonly CardDefinition[] = [
            { key: 'total_pages', label: 'Total Pages', icon: 'file' },
            { key: 'scored_above_70', label: 'Score > 70', icon: 'check' },
            { key: 'missing_meta', label: 'Missing Meta', icon: 'warning' },
            { key: 'noindex', label: 'Noindex', icon: 'lock' },
        ];

        const len = Math.min(cardDefs.length, MAX_CARDS);

        for (let i = 0; i < len; i++) {
            const def = cardDefs[i];
            if (def === undefined) {
                continue;
            }

            const card = document.createElement('div');
            card.className = 'bs-seo-dashboard__card';

            const value = document.createElement('span');
            value.className = 'bs-seo-dashboard__card-value';
            value.textContent = String(cards[def.key] ?? 0);

            const label = document.createElement('span');
            label.className = 'bs-seo-dashboard__card-label';
            label.textContent = def.label;

            card.appendChild(value);
            card.appendChild(label);
            container.appendChild(card);
        }
    }

    private renderTable(items: readonly DashboardItem[]): void {
        const container = document.getElementById('bs_seo_dashboard_table');
        if (container === null) {
            return;
        }

        if (items.length === 0) {
            container.innerHTML = '<p class="bs-seo-dashboard__empty">No items found.</p>';
            return;
        }

        const table = document.createElement('table');
        table.className = 'bs-seo-dashboard__data-table';

        const thead = document.createElement('thead');
        const headRow = document.createElement('tr');
        const columns = ['Title', 'Type', 'Score', 'Meta Title', 'Meta Desc', 'Focus KW', 'Robots'];
        const maxCols = 10;
        const colLen = Math.min(columns.length, maxCols);

        for (let i = 0; i < colLen; i++) {
            const th = document.createElement('th');
            th.textContent = columns[i] ?? '';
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

            const tdTitle = document.createElement('td');
            const titleLink = document.createElement('a');
            titleLink.href = item.edit_url ?? '#';
            titleLink.target = '_blank';
            titleLink.textContent = item.title ?? '(no title)';
            tdTitle.appendChild(titleLink);
            tr.appendChild(tdTitle);

            const tdType = document.createElement('td');
            tdType.textContent = item.post_type ?? '';
            tr.appendChild(tdType);

            const tdScore = document.createElement('td');
            const scoreBadge = document.createElement('span');
            const score = typeof item.score === 'number' ? item.score : parseInt(item.score ?? '0', 10);
            const safeScore = Number.isFinite(score) ? score : 0;
            scoreBadge.className = 'bs-seo-score-badge';

            if (safeScore >= 70) {
                scoreBadge.classList.add('bs-seo-score-badge--good');
            } else if (safeScore >= 40) {
                scoreBadge.classList.add('bs-seo-score-badge--ok');
            } else {
                scoreBadge.classList.add('bs-seo-score-badge--poor');
            }

            scoreBadge.textContent = String(safeScore);
            tdScore.appendChild(scoreBadge);
            tr.appendChild(tdScore);

            const tdMetaTitle = document.createElement('td');
            const hasMetaTitle = item.meta_title !== undefined && item.meta_title !== '';
            tdMetaTitle.textContent = hasMetaTitle ? 'Yes' : '-';
            tdMetaTitle.className = hasMetaTitle ? 'bs-seo-dash-yes' : 'bs-seo-dash-no';
            tr.appendChild(tdMetaTitle);

            const tdMetaDesc = document.createElement('td');
            const hasMetaDesc = item.meta_description !== undefined && item.meta_description !== '';
            tdMetaDesc.textContent = hasMetaDesc ? 'Yes' : '-';
            tdMetaDesc.className = hasMetaDesc ? 'bs-seo-dash-yes' : 'bs-seo-dash-no';
            tr.appendChild(tdMetaDesc);

            const tdFocus = document.createElement('td');
            tdFocus.textContent =
                item.focus_keyword !== undefined && item.focus_keyword !== '' ? item.focus_keyword : '-';
            tr.appendChild(tdFocus);

            const tdRobots = document.createElement('td');
            tdRobots.textContent = item.robots !== undefined && item.robots !== '' ? item.robots : 'index, follow';
            tr.appendChild(tdRobots);

            tbody.appendChild(tr);
        }

        table.appendChild(tbody);
        container.innerHTML = '';
        container.appendChild(table);
    }

    private renderPagination(totalPages: number): void {
        const container = document.getElementById('bs_seo_dashboard_pagination');
        if (container === null) {
            return;
        }

        container.innerHTML = '';

        if (totalPages <= 1) {
            return;
        }

        const maxPages = 20;
        const len = Math.min(totalPages, maxPages);

        for (let i = 1; i <= len; i++) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'bs-seo-dashboard__page-btn';

            if (i === this.currentPage) {
                btn.classList.add('bs-seo-dashboard__page-btn--active');
            }

            btn.textContent = String(i);
            btn.addEventListener('click', () => {
                void this.load(i);
            });
            container.appendChild(btn);
        }
    }

    private async bulkAnalyze(): Promise<void> {
        const btn = document.getElementById('bs_seo_bulk_analyze');
        if (btn instanceof HTMLButtonElement) {
            btn.disabled = true;
            btn.textContent = 'Analyzing...';
        }

        const formData = new FormData();
        formData.append('action', 'bs_admin_bulk_analyze_seo');
        formData.append('nonce', this.nonce);

        const result = await this.ajaxPostForm(formData);

        if (btn instanceof HTMLButtonElement) {
            btn.disabled = false;
            btn.textContent = 'Bulk Analyze';
        }

        if (result.success) {
            window.bsToast?.show(ajaxMessage(result, 'Analysis complete.'), 'success');
            void this.load(this.currentPage);
        } else {
            window.bsToast?.show(ajaxMessage(result, 'Analysis failed.'), 'error');
        }
    }

    private async pingEngines(): Promise<void> {
        const btn = document.getElementById('bs_seo_ping_engines');
        if (btn instanceof HTMLButtonElement) {
            btn.disabled = true;
            btn.textContent = 'Pinging...';
        }

        const formData = new FormData();
        formData.append('action', 'bs_admin_ping_search_engines');
        formData.append('nonce', this.nonce);

        const result = await this.ajaxPostForm(formData);

        if (btn instanceof HTMLButtonElement) {
            btn.disabled = false;
            btn.textContent = 'Ping Search Engines';
        }

        if (result.success) {
            window.bsToast?.show(ajaxMessage(result, 'Search engines pinged.'), 'success');
        } else {
            window.bsToast?.show(ajaxMessage(result, 'Ping failed.'), 'error');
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
