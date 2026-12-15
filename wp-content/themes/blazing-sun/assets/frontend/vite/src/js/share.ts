/**
 * Share — Web Share API "Share with a friend" buttons.
 *
 * Buttons are rendered by PHP (SSR). If the browser does not support
 * navigator.share(), this class removes the buttons from the DOM.
 * If supported, attaches click handlers to all .bs-si-shf elements.
 */

const MAX_BUTTONS = 20;
const SELECTOR = '.bs-si-shf';

interface ButtonEntry {
    readonly btn: HTMLElement;
    readonly parent: Node;
    readonly nextSibling: ChildNode | null;
}

class Share {
    private readonly buttonData: ButtonEntry[] = [];

    constructor() {
        const buttons = document.querySelectorAll<HTMLElement>(SELECTOR);
        if (buttons.length === 0) {
            return;
        }

        const supportsShare = typeof navigator.share === 'function';
        this.collectButtons(buttons);

        if (!supportsShare) {
            this.removeButtons();
            return;
        }

        this.detachButtons();
        this.init();
    }

    private collectButtons(buttons: NodeListOf<HTMLElement>): void {
        const len = Math.min(buttons.length, MAX_BUTTONS);
        for (let i = 0; i < len; i++) {
            const btn = buttons[i];
            if (btn === undefined) {
                continue;
            }
            const parent = btn.parentNode;
            if (parent === null) {
                continue;
            }
            this.buttonData.push({ btn, parent, nextSibling: btn.nextSibling });
        }
    }

    private removeButtons(): void {
        for (const entry of this.buttonData) {
            entry.btn.remove();
        }
    }

    private detachButtons(): void {
        for (const entry of this.buttonData) {
            entry.btn.remove();
        }
    }

    private init(): void {
        for (const entry of this.buttonData) {
            const { btn, parent, nextSibling } = entry;

            if (parent instanceof Node && parent.contains(btn)) {
                continue;
            }

            if (nextSibling !== null && nextSibling.parentNode === parent) {
                parent.insertBefore(btn, nextSibling);
            } else {
                parent.appendChild(btn);
            }

            btn.addEventListener('click', (e) => {
                this.handleClick(e);
            });
        }
    }

    private handleClick(e: Event): void {
        if (!(e.currentTarget instanceof HTMLElement)) {
            return;
        }
        const btn = e.currentTarget;
        const url = btn.dataset.url ?? window.location.href;
        const title = btn.dataset.title ?? document.title;
        const text = btn.dataset.text ?? '';

        navigator.share({ title, text, url }).catch(() => {
            /* User dismissed share dialog or share unavailable; nothing to do. */
        });
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        new Share();
    });
} else {
    new Share();
}
