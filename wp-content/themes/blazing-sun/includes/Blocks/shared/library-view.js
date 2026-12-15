/**
 * Behaviour shared by the block library (WordPress Interactivity API).
 * One small store per behaviour; a block picks one with data-wp-interactive.
 *
 * - blazing-sun/toggle     open / close (FAQ, collapsible content)
 * - blazing-sun/tabs       one panel visible at a time
 * - blazing-sun/video      load the player only when the visitor presses play
 * - blazing-sun/countdown  days / hours / minutes / seconds to a date
 * - blazing-sun/slider     previous / next on a scroll-snap track
 * - blazing-sun/share      copy the page address
 */
import { store, getContext, getElement } from '@wordpress/interactivity';

const SECOND_MS = 1000;

store('blazing-sun/toggle', {
    actions: {
        toggle() {
            const context = getContext();
            context.open = !context.open;
        },
    },
});

store('blazing-sun/tabs', {
    state: {
        get isSelected() {
            const context = getContext();
            return context.active === context.index;
        },
        get tabIndex() {
            const context = getContext();
            return context.active === context.index ? 0 : -1;
        },
    },
    actions: {
        select() {
            const context = getContext();
            context.active = context.index;
        },
        /* Left / right arrows move between tabs, as the ARIA tabs pattern asks. */
        onKey(event) {
            const context = getContext();
            const step = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0;
            if (step === 0) {
                return;
            }
            event.preventDefault();
            context.active = (context.active + step + context.count) % context.count;
            event.target.parentElement?.children[context.active]?.focus();
        },
    },
});

store('blazing-sun/video', {
    state: {
        get src() {
            const context = getContext();
            return context.playing ? context.src : undefined;
        },
    },
    actions: {
        play() {
            getContext().playing = true;
        },
    },
});

function two(value) {
    return String(value).padStart(2, '0');
}

store('blazing-sun/countdown', {
    callbacks: {
        init() {
            const context = getContext();
            const tick = () => {
                const left = Math.max(0, Math.floor((context.target - Date.now()) / SECOND_MS));
                context.days = String(Math.floor(left / 86400));
                context.hours = two(Math.floor((left % 86400) / 3600));
                context.minutes = two(Math.floor((left % 3600) / 60));
                context.seconds = two(left % 60);
                context.done = left === 0;
                if (left === 0) {
                    window.clearInterval(timer);
                }
            };
            const timer = window.setInterval(tick, SECOND_MS);
            tick();
            return () => window.clearInterval(timer);
        },
    },
});

function slide(direction) {
    const track = getElement()
        .ref?.closest('[data-wp-interactive="blazing-sun/slider"]')
        ?.querySelector('.bs-slider__track, [data-bs-track]');
    if (!track) {
        return;
    }
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    track.scrollBy({ left: direction * track.clientWidth, behavior: reduced ? 'auto' : 'smooth' });
}

store('blazing-sun/slider', {
    actions: {
        prev() {
            slide(-1);
        },
        next() {
            slide(1);
        },
    },
});

store('blazing-sun/share', {
    actions: {
        *copy() {
            const context = getContext();
            try {
                yield window.navigator.clipboard.writeText(context.url);
                context.copied = true;
            } catch (error) {
                // No clipboard permission: leave the button as it was, the links still work.
                console.warn('[bs-share] Copy failed:', error);
            }
        },
    },
});
