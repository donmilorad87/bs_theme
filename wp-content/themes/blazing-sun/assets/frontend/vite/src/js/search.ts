/**
 * Search — frontend fuzzy search with dropdown results.
 *
 * Debounces input, queries the REST API, and renders
 * a dropdown with matching pages/posts.
 */

const MAX_RESULTS = 20;
const DEBOUNCE_MS = 250;
const MIN_QUERY_LENGTH = 2;

interface SearchResult {
    readonly title: string;
    readonly url: string;
    readonly excerpt: string;
}

interface SearchResponse {
    readonly success: boolean;
    readonly data?: { readonly results?: readonly SearchResult[] };
}

export default class Search {
    private readonly container: HTMLElement | null;
    private readonly input: HTMLInputElement | null = null;
    private readonly dropdown: HTMLElement | null = null;
    private readonly restUrl: string = '';
    private debounceTimer: ReturnType<typeof setTimeout> | null = null;
    private abortCtrl: AbortController | null = null;

    constructor() {
        this.container = document.querySelector<HTMLElement>('.bs-sr');
        if (this.container === null) {
            return;
        }

        const input = this.container.querySelector<HTMLInputElement>('.bs-sr-input');
        const dropdown = this.container.querySelector<HTMLElement>('.bs-sr-dd');
        const restUrl = this.container.dataset.restUrl ?? '';

        if (input === null || dropdown === null || restUrl === '') {
            return;
        }

        this.input = input;
        this.dropdown = dropdown;
        this.restUrl = restUrl;

        this.bindEvents();
    }

    private bindEvents(): void {
        if (this.input === null || this.dropdown === null || this.container === null) {
            return;
        }

        this.input.addEventListener('input', () => {
            if (this.debounceTimer !== null) {
                clearTimeout(this.debounceTimer);
            }
            const query = this.input?.value.trim() ?? '';

            if (query.length < MIN_QUERY_LENGTH) {
                this.close();
                return;
            }

            this.debounceTimer = setTimeout(() => {
                void this.search(query);
            }, DEBOUNCE_MS);
        });

        this.input.addEventListener('focus', () => {
            if (
                this.input !== null &&
                this.dropdown !== null &&
                this.input.value.trim().length >= MIN_QUERY_LENGTH &&
                this.dropdown.children.length > 0
            ) {
                this.open();
            }
        });

        document.addEventListener('click', (e) => {
            if (this.container !== null && e.target instanceof Node && !this.container.contains(e.target)) {
                this.close();
            }
        });

        this.input.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                this.close();
                this.input?.blur();
            }

            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                this.navigateResults(e.key === 'ArrowDown' ? 1 : -1);
            }

            if (e.key === 'Enter') {
                const active = this.dropdown?.querySelector<HTMLElement>('.bs-sr-item--active');
                if (active !== null && active !== undefined) {
                    e.preventDefault();
                    const link = active.querySelector<HTMLAnchorElement>('a');
                    if (link !== null) {
                        window.location.href = link.href;
                    }
                }
            }
        });
    }

    private async search(query: string): Promise<void> {
        this.abortCtrl?.abort();
        this.abortCtrl = new AbortController();

        try {
            const url = `${this.restUrl}search?q=${encodeURIComponent(query)}&limit=10`;
            const response = await fetch(url, { signal: this.abortCtrl.signal });
            const data = (await response.json()) as SearchResponse;

            if (data.success && data.data?.results !== undefined) {
                this.renderResults(data.data.results, query);
            } else {
                this.renderEmpty();
            }
        } catch (err) {
            if (err instanceof Error && err.name !== 'AbortError') {
                this.renderEmpty();
            }
        }
    }

    private renderResults(results: readonly SearchResult[], query: string): void {
        if (this.dropdown === null) {
            return;
        }
        this.dropdown.innerHTML = '';

        if (results.length === 0) {
            this.renderEmpty();
            return;
        }

        const tokens = Search.queryTokens(query);
        const len = Math.min(results.length, MAX_RESULTS);
        for (let i = 0; i < len; i++) {
            const item = results[i];
            if (item === undefined) {
                continue;
            }
            const div = document.createElement('div');
            div.className = 'bs-sr-item';

            const link = document.createElement('a');
            link.href = item.url;
            link.className = 'bs-sr-link';

            const title = document.createElement('span');
            title.className = 'bs-sr-title';
            title.innerHTML = Search.highlight(item.title, tokens);

            const excerpt = document.createElement('span');
            excerpt.className = 'bs-sr-excerpt';
            excerpt.innerHTML = Search.highlight(item.excerpt, tokens);

            link.appendChild(title);
            link.appendChild(excerpt);
            div.appendChild(link);
            this.dropdown.appendChild(div);
        }

        this.open();
    }

    /** Split the user query into distinct, case-insensitive match tokens. */
    private static queryTokens(query: string): readonly string[] {
        const trimmed = query.trim();
        if (trimmed === '') {
            return [];
        }
        const seen = new Set<string>();
        const out: string[] = [];
        for (const raw of trimmed.split(/\s+/)) {
            const token = raw.toLowerCase();
            if (token !== '' && !seen.has(token)) {
                seen.add(token);
                out.push(raw);
            }
        }
        return out;
    }

    /** Escape HTML then wrap each occurrence of any token in <mark class="bs-sr-hl">. */
    private static highlight(text: string, tokens: readonly string[]): string {
        const escaped = Search.escapeHtml(text);
        if (tokens.length === 0 || escaped === '') {
            return escaped;
        }
        const pattern = tokens.map((t) => Search.escapeRegex(t)).join('|');
        const regex = new RegExp(`(${pattern})`, 'gi');
        return escaped.replace(regex, '<mark class="bs-sr-hl">$1</mark>');
    }

    private static escapeHtml(text: string): string {
        return text
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#39;');
    }

    private static escapeRegex(token: string): string {
        return token.replaceAll(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }

    private renderEmpty(): void {
        if (this.dropdown === null) {
            return;
        }
        this.dropdown.innerHTML = '<div class="bs-sr-empty">No results found.</div>';
        this.open();
    }

    private open(): void {
        this.dropdown?.classList.add('bs-sr-dd--open');
    }

    private close(): void {
        this.dropdown?.classList.remove('bs-sr-dd--open');
    }

    private navigateResults(direction: 1 | -1): void {
        if (this.dropdown === null) {
            return;
        }
        const items = this.dropdown.querySelectorAll<HTMLElement>('.bs-sr-item');
        if (items.length === 0) {
            return;
        }

        let activeIdx = -1;
        const len = Math.min(items.length, MAX_RESULTS);

        for (let i = 0; i < len; i++) {
            const item = items[i];
            if (item?.classList.contains('bs-sr-item--active') === true) {
                activeIdx = i;
                item.classList.remove('bs-sr-item--active');
                break;
            }
        }

        let nextIdx = activeIdx + direction;
        if (nextIdx < 0) {
            nextIdx = len - 1;
        } else if (nextIdx >= len) {
            nextIdx = 0;
        }

        const next = items[nextIdx];
        if (next !== undefined) {
            next.classList.add('bs-sr-item--active');
            next.scrollIntoView({ block: 'nearest' });
        }
    }
}
