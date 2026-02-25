/**
 * Share - Web Share API "Share with a friend" buttons.
 *
 * Buttons are rendered by PHP (SSR). If the browser does not support
 * navigator.share(), this class removes the buttons from the DOM.
 * If supported, attaches click handlers to all .bs-si-shf elements.
 *
 * @package BS_Custom
 */

const MAX_BUTTONS = 20;
const SELECTOR = '.bs-si-shf';

function assert(condition, message) {
    if (!condition) {
        throw new Error('Assertion failed: ' + (message || ''));
    }
}

class Share {
    constructor() {
        assert(typeof document !== 'undefined', 'document must exist');
        assert(typeof navigator !== 'undefined', 'navigator must exist');

        this._buttons = document.querySelectorAll(SELECTOR);

        if (!this._buttons.length) {
            return;
        }

        this._supportsShare = typeof navigator.share === 'function';
        this._buttonData = [];
        this._collectButtons();

        if (!this._supportsShare) {
            this._removeButtons();
            return;
        }

        this._detachButtons();
        this._init();
    }

    _collectButtons() {
        assert(this._buttons instanceof NodeList, 'buttons must be a NodeList');

        let count = 0;

        for (let i = 0; i < this._buttons.length; i++) {
            if (count >= MAX_BUTTONS) {
                break;
            }
            count++;

            const btn = this._buttons[i];
            const parent = btn.parentNode;
            const nextSibling = btn.nextSibling;

            if (!parent) {
                continue;
            }

            this._buttonData.push({
                btn,
                parent,
                nextSibling,
            });
        }
    }

    _removeButtons() {
        assert(Array.isArray(this._buttonData), 'buttonData must be an array');

        let count = 0;

        for (let i = 0; i < this._buttonData.length; i++) {
            if (count >= MAX_BUTTONS) {
                break;
            }
            count++;
            const btn = this._buttonData[i].btn;
            if (btn && btn.remove) {
                btn.remove();
            }
        }
    }

    _detachButtons() {
        assert(Array.isArray(this._buttonData), 'buttonData must be an array');

        let count = 0;

        for (let i = 0; i < this._buttonData.length; i++) {
            if (count >= MAX_BUTTONS) {
                break;
            }
            count++;
            const btn = this._buttonData[i].btn;
            if (btn && btn.remove) {
                btn.remove();
            }
        }
    }

    _init() {
        assert(Array.isArray(this._buttonData), 'buttonData must be an array');

        let count = 0;

        for (let i = 0; i < this._buttonData.length; i++) {
            if (count >= MAX_BUTTONS) {
                break;
            }
            count++;

            const entry = this._buttonData[i];
            const btn = entry.btn;
            const parent = entry.parent;
            const nextSibling = entry.nextSibling;

            if (!btn || !parent) {
                continue;
            }

            if (parent.contains(btn)) {
                continue;
            }

            if (nextSibling && nextSibling.parentNode === parent) {
                parent.insertBefore(btn, nextSibling);
            } else {
                parent.appendChild(btn);
            }

            btn.addEventListener('click', (e) => this._handleClick(e));
        }
    }

    _handleClick(e) {
        assert(e instanceof Event, 'e must be an Event');
        assert(e.currentTarget instanceof HTMLElement, 'target must be an HTMLElement');

        const btn = e.currentTarget;
        const url = btn.dataset.url || window.location.href;
        const title = btn.dataset.title || document.title;
        const text = btn.dataset.text || '';

        navigator.share({ title, text, url }).catch(() => {});
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => { new Share(); });
} else {
    new Share();
}
