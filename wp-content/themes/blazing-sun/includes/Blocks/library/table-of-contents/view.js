/**
 * BS Table of Contents — frontend (WordPress Interactivity API).
 *
 * - Reads the page's headings once, gives the ones without an id one, and lists them.
 * - Pins the bar while the reader is inside the content, hides it at the footer.
 * - Marks the current section, the ones already read, and the percent read.
 */
import { store, getContext, getElement } from '@wordpress/interactivity';

const MAX_HEADINGS = 100;
// A heading becomes the current one when it is this close to the top of the window.
const ACTIVATION_OFFSET_PX = 96;

function slug(text, used) {
    const base =
        text
            .toLowerCase()
            .trim()
            .replace(/[^\p{L}\p{N}]+/gu, '-')
            .replace(/^-+|-+$/g, '') || 'section';
    let id = base;
    let n = 2;
    while (used.has(id) || document.getElementById(id) !== null) {
        id = `${base}-${n}`;
        n += 1;
        if (n > MAX_HEADINGS + 2) {
            break;
        }
    }
    used.add(id);
    return id;
}

function content(ref) {
    return ref.closest('main') ?? document.querySelector('main') ?? document.body;
}

function collect(ref, selector) {
    const used = new Set();
    const items = [];
    const headings = content(ref).querySelectorAll(selector);
    const count = Math.min(headings.length, MAX_HEADINGS);

    for (let i = 0; i < count; i++) {
        const heading = headings[i];
        const label = heading.textContent.trim();
        if (label === '' || heading.closest('.bs-toc') !== null) {
            continue;
        }
        // Sub-headings printed inside a block (a question, a milestone) are not page sections.
        if (heading.tagName === 'H3' && heading.closest('[class*="wp-block-blazing-sun-"]') !== null) {
            continue;
        }
        if (heading.id === '') {
            heading.id = slug(label, used);
        }
        const index = items.length;
        items.push({
            id: heading.id,
            href: `#${encodeURIComponent(heading.id)}`,
            label,
            sub: heading.tagName === 'H3',
            index,
            num: String(index + 1).padStart(2, '0'),
        });
    }
    return items;
}

function measure(context, ref) {
    if (ref === null || context.items.length === 0) {
        context.pinned = false;
        return;
    }
    const box = content(ref).getBoundingClientRect();
    const footer = document.querySelector('footer');
    const footerTop = footer !== null ? footer.getBoundingClientRect().top : Infinity;

    context.pinned = box.top < 0 && footerTop > window.innerHeight * 0.5;
    if (!context.pinned) {
        context.open = false;
    }

    const readable = Math.max(1, box.height - window.innerHeight);
    context.pct = Math.min(100, Math.max(0, Math.round((-box.top / readable) * 100)));

    let active = 0;
    for (let i = 0; i < context.items.length; i++) {
        const heading = document.getElementById(context.items[i].id);
        if (heading !== null && heading.getBoundingClientRect().top <= ACTIVATION_OFFSET_PX) {
            active = i;
        }
    }
    // At the very bottom the last section can never reach the top of the window.
    const atBottom = window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4;
    context.active = atBottom ? context.items.length - 1 : active;
}

store('blazing-sun/toc', {
    state: {
        get pctText() {
            const context = getContext();
            return context.readLabel.replace('%s', String(context.pct));
        },
        get pctWidth() {
            return `${getContext().pct}%`;
        },
        get activeLabel() {
            const context = getContext();
            return context.items[context.active]?.label ?? '';
        },
        get isActive() {
            const context = getContext();
            return context.item.index === context.active;
        },
        get isVisited() {
            const context = getContext();
            return context.item.index < context.active;
        },
    },
    actions: {
        toggle() {
            const context = getContext();
            context.open = !context.open;
        },
        closeOnEscape(event) {
            const context = getContext();
            if (event.key === 'Escape' && context.open) {
                context.open = false;
                getElement().ref?.querySelector('.bs-toc__toggle')?.focus();
            }
        },
        jump(event) {
            const context = getContext();
            const target = document.getElementById(context.item.id);
            if (target === null) {
                return;
            }
            event.preventDefault();
            context.open = false;
            const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            target.scrollIntoView({ behavior: reduced ? 'auto' : 'smooth', block: 'start' });
            target.setAttribute('tabindex', '-1');
            target.focus({ preventScroll: true });
            window.history.replaceState(null, '', context.item.href);
        },
    },
    callbacks: {
        init() {
            const context = getContext();
            const { ref } = getElement();
            context.items = collect(ref, context.selector);
            measure(context, ref);
        },
        measure() {
            measure(getContext(), getElement().ref);
        },
    },
});
