/**
 * BS Blog / BS Blog (Category) — frontend (WordPress Interactivity API).
 *
 * The server renders the block. Filters and pagination ask the cached
 * blazing-sun/v1/blog-query endpoint for the next server-rendered HTML.
 */
import { store, getContext, getElement } from '@wordpress/interactivity';

function toInt(value, fallback) {
    const num = parseInt(value, 10);
    return Number.isNaN(num) ? fallback : num;
}

function checkedIds(block, tax) {
    const inputs = block.querySelectorAll('input[data-tax="' + tax + '"]:checked');
    return Array.from(inputs, (input) => toInt(input.value, 0)).filter((id) => id > 0);
}

function targetPage(action, current, total, jumpValue) {
    const pages = { first: 1, prev: current - 1, next: current + 1, last: total, jump: toInt(jumpValue, current) };
    const page = action in pages ? pages[action] : toInt(action, current);
    return Math.min(total, Math.max(1, page));
}

function paginationState(block) {
    const wrap = block.querySelector('.bs-blog-pagination');
    const jump = block.querySelector('.bs-blog-page-jump__input');
    return {
        current: wrap ? toInt(wrap.getAttribute('data-current'), 1) : 1,
        total: wrap ? toInt(wrap.getAttribute('data-total'), 1) : 1,
        jumpValue: jump ? jump.value : '',
    };
}

function showError(resultsEl, message) {
    const box = document.createElement('div');
    box.className = 'bs-blog-filter__empty';
    box.textContent = message;
    resultsEl.replaceChildren(box);
}

/* Results and pagination are server-rendered HTML with no directives inside,
 * so they are swapped as HTML instead of being described in the store. */
function* loadPage(block, context, page) {
    const params = new URLSearchParams({ page: String(page), per_page: String(context.perPage) });
    const categories = checkedIds(block, 'category');
    const tags = checkedIds(block, 'tag');
    if (categories.length > 0) {
        params.set('categories', categories.join(','));
    }
    if (tags.length > 0) {
        params.set('tags', tags.join(','));
    }
    if (context.lang) {
        params.set('lang', context.lang);
    }
    if (context.fixedCategory > 0) {
        params.set('fixed_category', String(context.fixedCategory));
    }

    const resultsEl = block.querySelector('[data-results]');
    const paginationEl = block.querySelector('[data-pagination]');
    context.loading = true;
    try {
        const response = yield fetch(context.restUrl + '?' + params.toString(), { credentials: 'same-origin' });
        const result = yield response.json();
        if (!response.ok || !result || !result.data || typeof result.data.html !== 'string') {
            throw new Error('Unexpected blog-query response: HTTP ' + response.status);
        }
        resultsEl.innerHTML = result.data.html;
        paginationEl.innerHTML = typeof result.data.pagination === 'string' ? result.data.pagination : '';
    } catch (error) {
        console.error('[bs-blog] Could not load posts', error);
        showError(resultsEl, context.errorText);
    }
    context.loading = false;
}

store('blazing-sun/blog', {
    actions: {
        *filter(event) {
            if (!event.target.matches('input[data-tax]')) {
                return;
            }
            const block = getElement().ref;
            yield* loadPage(block, getContext(), 1);
        },
        *clear() {
            const block = getElement().ref.closest('.bs-blog-filter');
            block.querySelectorAll('input[data-tax]:checked').forEach((input) => {
                input.checked = false;
            });
            yield* loadPage(block, getContext(), 1);
        },
        *paginate(event) {
            const button = event.target.closest('[data-page]');
            const jumpByKey = event.type === 'keydown' && event.key === 'Enter' && event.target.matches('.bs-blog-page-jump__input');
            if (!button && !jumpByKey) {
                return;
            }
            const block = getElement().ref.closest('.bs-blog-filter');
            const { current, total, jumpValue } = paginationState(block);
            const page = targetPage(button ? button.getAttribute('data-page') : 'jump', current, total, jumpValue);
            if (page === current) {
                return;
            }
            yield* loadPage(block, getContext(), page);
            block.scrollIntoView({ behavior: 'smooth', block: 'start' });
        },
    },
});
