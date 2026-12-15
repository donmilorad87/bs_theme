/**
 * BS Image Slider — frontend (WordPress Interactivity API).
 *
 * The track is plain CSS scroll-snap; this adds arrows, dots, looping and autoplay.
 * Autoplay stops while the pointer or the keyboard focus is on the slider, and never
 * starts for visitors who asked for reduced motion.
 */
import { store, getContext, getElement } from '@wordpress/interactivity';

function root() {
    return getElement().ref?.closest('.bs-islider') ?? null;
}

function show(context, slider, index) {
    const track = slider?.querySelector('.bs-islider__track');
    if (!track) {
        return;
    }
    const last = context.count - 1;
    let target = index;
    if (index < 0) {
        target = context.loop ? last : 0;
    } else if (index > last) {
        target = context.loop ? 0 : last;
    }
    const slide = track.children[target];
    if (!slide) {
        return;
    }
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    track.scrollTo({ left: slide.offsetLeft - track.offsetLeft, behavior: reduced ? 'auto' : 'smooth' });
    context.index = target;
}

store('blazing-sun/image-slider', {
    state: {
        get isCurrent() {
            const context = getContext();
            return context.index === context.dot;
        },
    },
    actions: {
        prev() {
            const context = getContext();
            show(context, root(), context.index - 1);
        },
        next() {
            const context = getContext();
            show(context, root(), context.index + 1);
        },
        go() {
            const context = getContext();
            show(context, root(), context.dot);
        },
        pause() {
            getContext().paused = true;
        },
        resume() {
            getContext().paused = false;
        },
    },
    callbacks: {
        init() {
            const context = getContext();
            const { ref } = getElement();
            if (!context.autoplay || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                return undefined;
            }
            const timer = window.setInterval(() => {
                if (!context.paused && !document.hidden) {
                    // Autoplay always wraps, otherwise it would stop at the last slide.
                    show(context, ref, context.index + 1 > context.count - 1 ? 0 : context.index + 1);
                }
            }, context.delay);
            return () => window.clearInterval(timer);
        },
        /* Keeps the dots right when the visitor swipes or scrolls the track. */
        onScroll() {
            const context = getContext();
            const track = getElement().ref;
            const first = track?.children[0];
            if (!first) {
                return;
            }
            const step = first.offsetWidth + parseFloat(window.getComputedStyle(track).columnGap || '0');
            context.index = Math.min(context.count - 1, Math.max(0, Math.round(track.scrollLeft / step)));
        },
    },
});
