/**
 * BackToTop — scroll-to-top button visibility and click handler.
 *
 * Shows a fixed button when the user scrolls past a threshold,
 * then smooth-scrolls to the top on click. Scroll events are
 * throttled with requestAnimationFrame (~60 fps).
 */

const SCROLL_THRESHOLD = 300;
const MAX_SCROLL_Y = 999999;
const VISIBLE_CLASS = 'bs-btt-v';

export default class BackToTop {
    private readonly button: HTMLElement | null;
    private ticking = false;

    constructor() {
        this.button = document.getElementById('bs-btt');
        if (this.button === null) {
            return;
        }

        this.bindScroll();
        this.bindClick();
        this.onScroll();
    }

    private bindScroll(): void {
        window.addEventListener('scroll', () => {
            if (!this.ticking) {
                this.ticking = true;
                window.requestAnimationFrame(() => {
                    this.onScroll();
                    this.ticking = false;
                });
            }
        });
    }

    private bindClick(): void {
        this.button?.addEventListener('click', () => {
            this.scrollToTop();
        });
    }

    private onScroll(): void {
        if (this.button === null) {
            return;
        }
        const scrollY = Math.min(window.scrollY, MAX_SCROLL_Y);
        if (scrollY > SCROLL_THRESHOLD) {
            this.button.classList.add(VISIBLE_CLASS);
        } else {
            this.button.classList.remove(VISIBLE_CLASS);
        }
    }

    private scrollToTop(): void {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
}
