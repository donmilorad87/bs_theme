/**
 * Admin SEO — Sitemap tab controller.
 *
 * General sub-panel : enable toggle, post-type toggles, save/regenerate.
 * Sitemap Index sub-panel : language → type → item tree with:
 *   - per-item inline priority/changefreq/exclude editing (auto-saved, 600 ms debounce)
 *   - HTML5 drag-and-drop row reordering (order saved automatically, 800 ms debounce)
 */

import { ajaxMessage, type AjaxPayload, type AjaxResult } from '@shared-types/admin-ajax.ts';

interface SitemapType {
    readonly slug: string;
    readonly label: string;
    readonly count: number;
    readonly enabled?: boolean;
}

interface SitemapLang {
    readonly iso2: string;
    readonly label: string;
}

interface SitemapTreeData extends AjaxPayload {
    readonly langs?: readonly SitemapLang[];
    readonly types?: readonly SitemapType[];
}

interface SitemapItem {
    readonly id: number | string;
    readonly title?: string;
    readonly url: string;
    readonly edit_url?: string;
    readonly priority?: string;
    readonly changefreq?: string;
    readonly excluded?: boolean;
    readonly lastmod?: string;
}

interface SitemapItemsData extends AjaxPayload {
    readonly items?: readonly SitemapItem[];
}

interface SitemapLangCountsData extends AjaxPayload {
    readonly counts?: Readonly<Record<string, number | string>>;
}

interface SettingsGlobalData extends AjaxPayload {
    readonly sitemap_enabled?: boolean | 'on' | 'off';
    readonly sitemap_post_types?: string;
}

export default class Admin_Seo_Sitemap {
    public static readonly PRIORITIES: readonly string[] = [
        'auto',
        '0.1',
        '0.2',
        '0.3',
        '0.4',
        '0.5',
        '0.6',
        '0.7',
        '0.8',
        '0.9',
        '1.0',
    ];
    public static readonly CHANGEFREQS: readonly string[] = [
        'auto',
        'always',
        'hourly',
        'daily',
        'weekly',
        'monthly',
        'yearly',
        'never',
    ];

    private readonly nonce: string;
    private readonly ajaxUrl: string;
    private readonly saveTimers = new Map<string, ReturnType<typeof setTimeout>>();
    private readonly orderTimers = new Map<string, ReturnType<typeof setTimeout>>();
    private readonly rowFields = new WeakMap<
        HTMLTableRowElement,
        { priority: HTMLSelectElement; freq: HTMLSelectElement; toggle: HTMLInputElement }
    >();
    private enabledTypes: readonly string[] = [];

    constructor(nonce: string, ajaxUrl: string) {
        this.nonce = nonce;
        this.ajaxUrl = ajaxUrl;

        this.bindEvents();
        void this.loadSettings();
    }

    /* ─── Event binding ──────────────────────────────────────── */

    private bindEvents(): void {
        document.getElementById('bs_seo_sitemap_save')?.addEventListener('click', () => {
            void this.save();
        });

        document.getElementById('bs_seo_sitemap_regenerate')?.addEventListener('click', () => {
            void this.regenerate();
        });

        const enabledToggle = document.getElementById('bs_seo_sitemap_enabled');
        if (enabledToggle instanceof HTMLInputElement) {
            enabledToggle.addEventListener('change', () => {
                this.applySitemapEnabledState(enabledToggle.checked);
                void this.save();
            });
        }
    }

    /* ─── Load settings → populate type toggles → load tree ─── */

    private async loadSettings(): Promise<void> {
        const fd = new FormData();
        fd.append('action', 'bs_admin_load_seo_global');
        fd.append('nonce', this.nonce);

        const result = await this.ajaxPostForm<SettingsGlobalData>(fd);
        if (!result.success) {
            return;
        }

        const data = result.data;

        const toggle = document.getElementById('bs_seo_sitemap_enabled');
        if (toggle instanceof HTMLInputElement) {
            toggle.checked = data.sitemap_enabled === 'on' || data.sitemap_enabled === true;
            this.applySitemapEnabledState(toggle.checked);
        }

        let enabledTypes: unknown = [];
        if (typeof data.sitemap_post_types === 'string' && data.sitemap_post_types !== '') {
            try {
                enabledTypes = JSON.parse(data.sitemap_post_types);
            } catch {
                /* ignore bad JSON */
            }
        }
        this.enabledTypes = Array.isArray(enabledTypes) ? (enabledTypes as string[]) : [];

        await this.loadTreeTypes();
    }

    /* ─── Fetch type/lang data, render toggles + tree ─────────── */

    private async loadTreeTypes(): Promise<void> {
        const fd = new FormData();
        fd.append('action', 'bs_admin_get_sitemap_tree_types');
        fd.append('nonce', this.nonce);

        const result = await this.ajaxPostForm<SitemapTreeData>(fd);
        if (!result.success) {
            return;
        }

        this.renderTypeToggles(result.data.types ?? []);
        this.loadTree(result.data);
    }

    /* ─── Post-type toggle grid (exclude attachment) ────────────  */

    private renderTypeToggles(types: readonly SitemapType[]): void {
        const grid = document.getElementById('bs_sitemap_type_toggles');
        if (grid === null) {
            return;
        }

        grid.innerHTML = '';

        const maxTypes = 20;
        let rendered = 0;

        for (const type of types) {
            if (rendered >= maxTypes) {
                break;
            }

            if (type.slug === 'attachment') {
                continue;
            }
            rendered++;

            const isEnabled =
                this.enabledTypes.length === 0 ? Boolean(type.enabled) : this.enabledTypes.includes(type.slug);

            const label = document.createElement('label');
            label.className = 'bs-sitemap-type-toggle';

            const cb = document.createElement('input');
            cb.type = 'checkbox';
            cb.value = type.slug;
            cb.checked = isEnabled;
            cb.setAttribute('data-type-toggle', type.slug);
            cb.addEventListener('change', () => {
                void this.save();
            });

            label.appendChild(cb);
            label.appendChild(document.createTextNode(` ${type.label} (${String(type.count)})`));
            grid.appendChild(label);
        }
    }

    /* ─── Save general form ──────────────────────────────────── */

    private async save(): Promise<void> {
        const enabledToggle = document.getElementById('bs_seo_sitemap_enabled');
        const typeBoxes = document.querySelectorAll<HTMLInputElement>('[data-type-toggle]');

        const enabledPostTypes: string[] = [];
        const maxBoxes = 20;
        const len = Math.min(typeBoxes.length, maxBoxes);

        for (let i = 0; i < len; i++) {
            const cb = typeBoxes[i];
            if (cb?.checked === true) {
                enabledPostTypes.push(cb.value);
            }
        }

        const payload = {
            sitemap_enabled: enabledToggle instanceof HTMLInputElement && enabledToggle.checked ? 'on' : 'off',
            sitemap_excluded: '',
            sitemap_post_types: enabledPostTypes,
        };

        const fd = new FormData();
        fd.append('action', 'bs_admin_save_seo_sitemap');
        fd.append('nonce', this.nonce);
        fd.append('input', JSON.stringify(payload));

        const result = await this.ajaxPostForm(fd);

        if (result.success) {
            window.bsToast?.show(ajaxMessage(result, 'Sitemap settings saved.'), 'success');
            this.enabledTypes = enabledPostTypes;
        } else {
            window.bsToast?.show(ajaxMessage(result, 'Error saving sitemap settings.'), 'error');
        }
    }

    /* ─── Regenerate cache ───────────────────────────────────── */

    private async regenerate(): Promise<void> {
        const btn = document.getElementById('bs_seo_sitemap_regenerate');
        if (btn instanceof HTMLButtonElement) {
            btn.disabled = true;
            btn.classList.add('is-regenerating');
        }

        const fd = new FormData();
        fd.append('action', 'bs_admin_regenerate_sitemap');
        fd.append('nonce', this.nonce);

        const result = await this.ajaxPostForm(fd);

        if (btn instanceof HTMLButtonElement) {
            btn.disabled = false;
            btn.classList.remove('is-regenerating');
        }

        if (result.success) {
            window.bsToast?.show(ajaxMessage(result, 'Sitemap regenerated.'), 'success');
            this.saveTimers.clear();
            this.orderTimers.clear();
        } else {
            window.bsToast?.show(ajaxMessage(result, 'Error regenerating sitemap.'), 'error');
        }
    }

    /* ─── Sitemap enabled/disabled visibility ────────────────── */

    private applySitemapEnabledState(enabled: boolean): void {
        const typesSection = document.querySelector<HTMLElement>('section.bs-sitemap-types');
        const regenBtn = document.getElementById('bs_seo_sitemap_regenerate');
        const indexLabel = document.querySelector<HTMLElement>(
            '.bs-sitemap-subtabs__label[for="bs_sitemap_subtab_index"]'
        );
        const indexPanel = document.querySelector<HTMLElement>('.bs-sitemap-subpanel--index');

        if (typesSection !== null) {
            typesSection.hidden = !enabled;
        }
        if (regenBtn instanceof HTMLButtonElement) {
            regenBtn.disabled = !enabled;
        }
        indexLabel?.classList.toggle('bs-sitemap-subtab--disabled', !enabled);
        indexPanel?.classList.toggle('bs-sitemap-subpanel--disabled', !enabled);
    }

    /* ─── Tree: languages → types → items ──────────────────────── */

    private loadTree(treeData: SitemapTreeData): void {
        const root = document.getElementById('bs_sitemap_tree_root');
        if (root === null) {
            return;
        }

        root.innerHTML = '';

        const langs = treeData.langs ?? [];
        const types = treeData.types ?? [];
        if (langs.length === 0) {
            root.textContent = 'No languages configured.';
            return;
        }

        const realLangs = langs.filter((l) => l.iso2 !== '');

        /* Single (or no) language: skip language level, show types directly */
        if (realLangs.length <= 1) {
            const iso2 = realLangs[0]?.iso2 ?? '';
            const maxTypes = 20;
            const len = Math.min(types.length, maxTypes);

            for (let i = 0; i < len; i++) {
                const type = types[i];
                if (type !== undefined) {
                    root.appendChild(this.buildTypeAccordion(type, iso2));
                }
            }
            return;
        }

        const maxLangs = 50;
        const len = Math.min(realLangs.length, maxLangs);

        for (let i = 0; i < len; i++) {
            const lang = realLangs[i];
            if (lang !== undefined) {
                root.appendChild(this.buildLangAccordion(lang, types));
            }
        }
    }

    private buildLangAccordion(lang: SitemapLang, types: readonly SitemapType[]): HTMLDivElement {
        const wrap = document.createElement('div');
        wrap.className = 'bs-sitemap-lang';
        wrap.dataset.lang = lang.iso2;

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'bs-sitemap-lang__header';
        btn.setAttribute('aria-expanded', 'false');

        const chevron = document.createElement('span');
        chevron.className = 'bs-sitemap-lang__chevron';
        chevron.textContent = '▶';

        const isoBadge = document.createElement('span');
        isoBadge.className = 'bs-sitemap-lang__iso';
        isoBadge.textContent = lang.iso2.toUpperCase();

        btn.appendChild(chevron);
        btn.appendChild(document.createTextNode(` ${lang.label} `));
        btn.appendChild(isoBadge);

        const body = document.createElement('div');
        body.className = 'bs-sitemap-lang__body';
        body.hidden = true;

        btn.addEventListener('click', () => {
            const open = !body.hidden;
            body.hidden = open;
            btn.setAttribute('aria-expanded', String(!open));
            chevron.style.transform = open ? '' : 'rotate(90deg)';

            if (!open && body.childElementCount === 0) {
                void this.openLang(lang.iso2, types, body);
            }
        });

        wrap.appendChild(btn);
        wrap.appendChild(body);
        return wrap;
    }

    private async openLang(iso2: string, types: readonly SitemapType[], body: HTMLElement): Promise<void> {
        body.innerHTML = '';

        const maxTypes = 20;
        const len = Math.min(types.length, maxTypes);
        for (let i = 0; i < len; i++) {
            const type = types[i];
            if (type !== undefined) {
                body.appendChild(this.buildTypeAccordion(type, iso2));
            }
        }

        const fd = new FormData();
        fd.append('action', 'bs_admin_get_sitemap_lang_counts');
        fd.append('nonce', this.nonce);
        fd.append('lang', iso2);

        const result = await this.ajaxPostForm<SitemapLangCountsData>(fd);

        if (!result.success || result.data.counts === undefined) {
            return;
        }

        const counts = result.data.counts;
        const maxBadges = 20;
        const typeWraps = body.querySelectorAll<HTMLElement>('.bs-sitemap-type');
        const wrapsLen = Math.min(typeWraps.length, maxBadges);

        for (let i = 0; i < wrapsLen; i++) {
            const typeWrap = typeWraps[i];
            if (typeWrap === undefined) {
                continue;
            }
            const slug = typeWrap.dataset.type;
            const badge = typeWrap.querySelector<HTMLElement>('.bs-sitemap-count');
            const count = slug !== undefined ? counts[slug] : undefined;
            if (badge !== null && count !== undefined) {
                badge.textContent = String(count);
            }
        }
    }

    /* ─── Tree: post-type level ──────────────────────────────── */

    private buildTypeAccordion(type: SitemapType, iso2: string): HTMLDivElement {
        const wrap = document.createElement('div');
        wrap.className = 'bs-sitemap-type';
        wrap.dataset.type = type.slug;
        wrap.dataset.lang = iso2;

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'bs-sitemap-type__header';
        btn.setAttribute('aria-expanded', 'false');

        const chevron = document.createElement('span');
        chevron.className = 'bs-sitemap-type__chevron';
        chevron.textContent = '▶';

        const countBadge = document.createElement('span');
        countBadge.className = 'bs-sitemap-count';
        countBadge.textContent = String(type.count);

        btn.appendChild(chevron);
        btn.appendChild(document.createTextNode(` ${type.label} `));
        btn.appendChild(countBadge);

        const body = document.createElement('div');
        body.className = 'bs-sitemap-type__body';
        body.hidden = true;

        btn.addEventListener('click', () => {
            const open = !body.hidden;
            body.hidden = open;
            btn.setAttribute('aria-expanded', String(!open));
            chevron.style.transform = open ? '' : 'rotate(90deg)';

            if (!open && body.childElementCount === 0) {
                void this.openType(type.slug, iso2, body);
            }
        });

        wrap.appendChild(btn);
        wrap.appendChild(body);
        return wrap;
    }

    /* ─── Tree: item list ────────────────────────────────────── */

    private async openType(type: string, lang: string, body: HTMLElement): Promise<void> {
        body.innerHTML = '<p class="bs-sitemap-spinner">Loading&#8230;</p>';

        const headerBtn = body.previousElementSibling;
        const badge =
            headerBtn instanceof HTMLElement ? headerBtn.querySelector<HTMLElement>('.bs-sitemap-count') : null;
        if (badge !== null) {
            badge.textContent = '\u2026';
        }

        const fd = new FormData();
        fd.append('action', 'bs_admin_get_sitemap_tree_items');
        fd.append('nonce', this.nonce);
        fd.append('type', type);
        fd.append('lang', lang);

        const result = await this.ajaxPostForm<SitemapItemsData>(fd);

        if (!result.success) {
            body.innerHTML = '<p class="bs-sitemap-error">Failed to load items.</p>';
            if (badge !== null) {
                badge.textContent = '?';
            }
            return;
        }

        const items = result.data.items ?? [];
        body.innerHTML = '';

        if (badge !== null) {
            badge.textContent = String(items.length);
        }

        if (items.length === 0) {
            body.innerHTML = '<p class="bs-sitemap-empty">No items found.</p>';
            return;
        }

        body.appendChild(this.buildItemTable(items, type, lang));
    }

    private buildItemTable(items: readonly SitemapItem[], type: string, lang: string): HTMLTableElement {
        const table = document.createElement('table');
        table.className = 'bs-sitemap-items';

        const thead = document.createElement('thead');
        thead.innerHTML = `<tr>
            <th class="bs-sitemap-items__handle-col" aria-label="Drag to reorder"></th>
            <th>Title</th>
            <th>URL</th>
            <th>Priority</th>
            <th>Changefreq</th>
            <th>Exclude</th>
            <th>Last Modified</th>
            <th></th>
        </tr>`;
        table.appendChild(thead);

        const tbody = document.createElement('tbody');
        const maxItems = 200;
        const len = Math.min(items.length, maxItems);

        for (let i = 0; i < len; i++) {
            const item = items[i];
            if (item !== undefined) {
                tbody.appendChild(this.renderItemRow(item, type));
            }
        }

        this.bindDragAndDrop(tbody, type, lang);
        table.appendChild(tbody);
        return table;
    }

    private renderItemRow(item: SitemapItem, type: string): HTMLTableRowElement {
        const tr = document.createElement('tr');
        tr.dataset.itemId = String(item.id);
        tr.draggable = true;

        if (item.excluded === true) {
            tr.classList.add('bs-sitemap-item--excluded');
        }

        /* Drag handle */
        const tdHandle = document.createElement('td');
        tdHandle.className = 'bs-sitemap-items__handle';
        tdHandle.textContent = '⠿';
        tdHandle.setAttribute('aria-hidden', 'true');

        tr.addEventListener('dragstart', (e) => {
            e.dataTransfer?.setData('text/plain', String(item.id));
            if (e.dataTransfer !== null) {
                e.dataTransfer.effectAllowed = 'move';
            }
            tr.classList.add('bs-sitemap-item--dragging');
        });
        tr.addEventListener('dragend', () => {
            tr.classList.remove('bs-sitemap-item--dragging');
        });

        /* Title */
        const tdTitle = document.createElement('td');
        tdTitle.className = 'bs-sitemap-items__title';
        const editLink = document.createElement('a');
        editLink.href = item.edit_url ?? '#';
        editLink.target = '_blank';
        editLink.rel = 'noopener';
        editLink.textContent = item.title !== undefined && item.title !== '' ? item.title : '(no title)';
        tdTitle.appendChild(editLink);

        /* URL */
        const tdUrl = document.createElement('td');
        tdUrl.className = 'bs-sitemap-items__url-cell';
        const urlWrap = document.createElement('div');
        urlWrap.className = 'bs-sitemap-items__url';

        const urlText = document.createElement('span');
        urlText.className = 'bs-sitemap-items__url-text';
        urlText.textContent = item.url;
        urlText.title = item.url;

        const copyBtn = document.createElement('button');
        copyBtn.type = 'button';
        copyBtn.className = 'bs-sitemap-items__copy-btn';
        copyBtn.title = 'Copy URL';
        copyBtn.setAttribute('aria-label', 'Copy URL');
        copyBtn.innerHTML = '&#x2398;';
        copyBtn.addEventListener('click', () => {
            void navigator.clipboard.writeText(item.url).then(() => {
                copyBtn.innerHTML = '&#x2713;';
                setTimeout(() => {
                    copyBtn.innerHTML = '&#x2398;';
                }, 1500);
            });
        });

        const openBtn = document.createElement('a');
        openBtn.href = item.url;
        openBtn.target = '_blank';
        openBtn.rel = 'noopener';
        openBtn.className = 'bs-sitemap-items__open-btn';
        openBtn.title = 'Open URL';
        openBtn.setAttribute('aria-label', 'Open URL');
        openBtn.innerHTML = '&#x2197;';

        urlWrap.appendChild(urlText);
        urlWrap.appendChild(copyBtn);
        urlWrap.appendChild(openBtn);
        tdUrl.appendChild(urlWrap);

        /* Priority */
        const tdPriority = document.createElement('td');
        const selPriority = this.buildSelect(Admin_Seo_Sitemap.PRIORITIES, item.priority ?? 'auto');
        selPriority.dataset.field = 'priority';
        selPriority.addEventListener('change', () => {
            this.scheduleAutoSave(item, type, tr);
        });
        tdPriority.appendChild(selPriority);

        /* Changefreq */
        const tdFreq = document.createElement('td');
        const selFreq = this.buildSelect(Admin_Seo_Sitemap.CHANGEFREQS, item.changefreq ?? 'auto');
        selFreq.dataset.field = 'changefreq';
        selFreq.addEventListener('change', () => {
            this.scheduleAutoSave(item, type, tr);
        });
        tdFreq.appendChild(selFreq);

        /* Exclude toggle */
        const tdExclude = document.createElement('td');
        tdExclude.className = 'bs-sitemap-items__exclude-cell';
        const toggleLabel = document.createElement('label');
        toggleLabel.className = 'bs-seo-toggle';
        const toggleInput = document.createElement('input');
        toggleInput.type = 'checkbox';
        toggleInput.checked = item.excluded === true;
        toggleInput.className = 'bs-seo-toggle__input';
        toggleInput.dataset.field = 'excluded';
        toggleInput.addEventListener('change', () => {
            tr.classList.toggle('bs-sitemap-item--excluded', toggleInput.checked);
            this.scheduleAutoSave(item, type, tr);
        });
        const toggleSlider = document.createElement('span');
        toggleSlider.className = 'bs-seo-toggle__slider';
        toggleLabel.appendChild(toggleInput);
        toggleLabel.appendChild(toggleSlider);
        tdExclude.appendChild(toggleLabel);

        /* Last modified */
        const tdLastmod = document.createElement('td');
        tdLastmod.className = 'bs-sitemap-items__lastmod';
        tdLastmod.textContent = item.lastmod !== undefined && item.lastmod !== '' ? item.lastmod : '—';

        /* Status */
        const tdStatus = document.createElement('td');
        tdStatus.className = 'bs-sitemap-item-status';

        tr.appendChild(tdHandle);
        tr.appendChild(tdTitle);
        tr.appendChild(tdUrl);
        tr.appendChild(tdPriority);
        tr.appendChild(tdFreq);
        tr.appendChild(tdExclude);
        tr.appendChild(tdLastmod);
        tr.appendChild(tdStatus);

        this.rowFields.set(tr, { priority: selPriority, freq: selFreq, toggle: toggleInput });

        return tr;
    }

    /* ─── Drag-and-drop ──────────────────────────────────────── */

    private bindDragAndDrop(tbody: HTMLTableSectionElement, type: string, lang: string): void {
        tbody.addEventListener('dragover', (e) => {
            e.preventDefault();
            if (e.dataTransfer !== null) {
                e.dataTransfer.dropEffect = 'move';
            }

            const dragging = tbody.querySelector<HTMLTableRowElement>('.bs-sitemap-item--dragging');
            if (dragging === null) {
                return;
            }

            for (const r of tbody.querySelectorAll('.bs-sitemap-item--drop-before')) {
                r.classList.remove('bs-sitemap-item--drop-before');
            }

            const afterEl = this.getDragAfterElement(tbody, e.clientY);
            if (afterEl !== null) {
                afterEl.classList.add('bs-sitemap-item--drop-before');
                tbody.insertBefore(dragging, afterEl);
            } else {
                tbody.appendChild(dragging);
            }
        });

        tbody.addEventListener('dragleave', (e) => {
            const related = e.relatedTarget;
            if (related instanceof Node && tbody.contains(related)) {
                return;
            }
            for (const r of tbody.querySelectorAll('.bs-sitemap-item--drop-before')) {
                r.classList.remove('bs-sitemap-item--drop-before');
            }
        });

        tbody.addEventListener('drop', (e) => {
            e.preventDefault();
            for (const r of tbody.querySelectorAll('.bs-sitemap-item--drop-before')) {
                r.classList.remove('bs-sitemap-item--drop-before');
            }
            this.scheduleOrderSave(tbody, type, lang);
        });
    }

    private getDragAfterElement(container: HTMLElement, y: number): HTMLTableRowElement | null {
        const rows = container.querySelectorAll<HTMLTableRowElement>('tr:not(.bs-sitemap-item--dragging)');

        let closest: HTMLTableRowElement | null = null;
        let closestOffset = Number.NEGATIVE_INFINITY;

        const maxRows = 500;
        const len = Math.min(rows.length, maxRows);

        for (let i = 0; i < len; i++) {
            const row = rows[i];
            if (row === undefined) {
                continue;
            }

            const box = row.getBoundingClientRect();
            const offset = y - box.top - box.height / 2;

            if (offset < 0 && offset > closestOffset) {
                closestOffset = offset;
                closest = row;
            }
        }

        return closest;
    }

    private scheduleOrderSave(tbody: HTMLTableSectionElement, type: string, lang: string): void {
        const key = `${type}_${lang}`;
        const existing = this.orderTimers.get(key);
        if (existing !== undefined) {
            clearTimeout(existing);
        }

        const timer = setTimeout(() => {
            void this.runOrderSave(tbody, type, lang, key);
        }, 800);

        this.orderTimers.set(key, timer);
    }

    private async runOrderSave(tbody: HTMLTableSectionElement, type: string, lang: string, key: string): Promise<void> {
        const rows = tbody.querySelectorAll<HTMLTableRowElement>('tr[data-item-id]');
        const ids: number[] = [];
        const maxRows = 500;
        const len = Math.min(rows.length, maxRows);
        for (let i = 0; i < len; i++) {
            const r = rows[i];
            if (r === undefined) {
                continue;
            }
            const parsed = parseInt(r.dataset.itemId ?? '0', 10);
            if (Number.isFinite(parsed)) {
                ids.push(parsed);
            }
        }

        const fd = new FormData();
        fd.append('action', 'bs_admin_save_sitemap_order');
        fd.append('nonce', this.nonce);
        fd.append('input', JSON.stringify({ type, lang, ids }));

        await this.ajaxPostForm(fd);
        this.orderTimers.delete(key);
    }

    /* ─── Auto-save per item ─────────────────────────────────── */

    private scheduleAutoSave(item: SitemapItem, type: string, tr: HTMLTableRowElement): void {
        const key = String(item.id);
        const existing = this.saveTimers.get(key);
        if (existing !== undefined) {
            clearTimeout(existing);
        }

        const statusCell = tr.querySelector<HTMLElement>('.bs-sitemap-item-status');
        if (statusCell !== null) {
            statusCell.textContent = 'Saving\u2026';
            statusCell.className = 'bs-sitemap-item-status bs-sitemap-item-status--saving';
        }

        const timer = setTimeout(() => {
            void this.saveItem(item, type, tr, key);
        }, 600);
        this.saveTimers.set(key, timer);
    }

    private async saveItem(item: SitemapItem, type: string, tr: HTMLTableRowElement, key: string): Promise<void> {
        const fields = this.rowFields.get(tr);
        const priority = fields?.priority.value ?? 'auto';
        const changefreq = fields?.freq.value ?? 'auto';
        const excluded = fields?.toggle.checked ?? false;

        const fd = new FormData();
        fd.append('action', 'bs_admin_save_sitemap_item');
        fd.append('nonce', this.nonce);
        fd.append('input', JSON.stringify({ id: item.id, type, priority, changefreq, excluded }));

        const result = await this.ajaxPostForm(fd);
        const statusCell = tr.querySelector<HTMLElement>('.bs-sitemap-item-status');

        this.saveTimers.delete(key);

        if (result.success) {
            if (statusCell !== null) {
                statusCell.textContent = '\u2713 Saved';
                statusCell.className = 'bs-sitemap-item-status bs-sitemap-item-status--saved';
                setTimeout(() => {
                    statusCell.textContent = '';
                }, 2500);
            }
        } else if (statusCell !== null) {
            statusCell.textContent = '\u2717 Error';
            statusCell.className = 'bs-sitemap-item-status bs-sitemap-item-status--error';
        }
    }

    /* ─── Helpers ────────────────────────────────────────────── */

    private buildSelect(options: readonly string[], selected: string): HTMLSelectElement {
        const sel = document.createElement('select');
        sel.className = 'bs-seo-form__select bs-sitemap-select';

        const maxOpts = 20;
        const len = Math.min(options.length, maxOpts);

        for (let i = 0; i < len; i++) {
            const opt = options[i];
            if (opt === undefined) {
                continue;
            }
            const option = document.createElement('option');
            option.value = opt;
            option.textContent = opt;
            if (opt === selected) {
                option.selected = true;
            }
            sel.appendChild(option);
        }

        return sel;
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
}
