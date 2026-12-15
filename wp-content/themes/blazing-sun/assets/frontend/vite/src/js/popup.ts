/**
 * Popup — the one behaviour every popup in the theme shares.
 *
 * Markup comes from PHP (`BlazingSun\Template\Popup::render()`):
 *
 *   <button data-bs-popup-open="ID">…</button>
 *   <dialog id="ID" class="bs-pop" data-bs-popup="center|top-left|top-right|bottom-left|bottom-right"
 *           [data-bs-popup-locked] [data-bs-popup-auto]>
 *     <div data-bs-popup-drag></div>                      mobile swipe bar
 *     <header>… <button data-bs-popup-close>×</button></header>
 *     <div class="bs-pop-bd">…</div>
 *   </dialog>
 *
 * - `center` opens as a modal: blurred backdrop, page scroll blocked.
 * - A corner opens non-modal: no backdrop, the page scrolls underneath.
 * - `data-bs-popup-locked` (GDPR and the like): Esc, the backdrop and the swipe do
 *   nothing; only a `data-bs-popup-close` button inside it, or `Popup.close()`, closes it.
 * - `data-bs-popup-auto` opens it on page load.
 */

const SWIPE_CLOSE_PX = 80;
const LOCK_CLASS = 'bs-pop-lock';
const SELECTOR = 'dialog.bs-pop';

interface Drag {
    dialog: HTMLDialogElement;
    startY: number;
    distance: number;
}

function find(id: string): HTMLDialogElement | null {
    const element = document.getElementById(id);
    return element instanceof HTMLDialogElement && element.matches(SELECTOR) ? element : null;
}

function isModal(dialog: HTMLDialogElement): boolean {
    return (dialog.dataset.bsPopup ?? 'center') === 'center';
}

function isLocked(dialog: HTMLDialogElement): boolean {
    return dialog.hasAttribute('data-bs-popup-locked');
}

function syncScrollLock(): void {
    const modalOpen = Array.from(document.querySelectorAll<HTMLDialogElement>(SELECTOR)).some(
        (dialog) => dialog.open && isModal(dialog)
    );
    document.documentElement.classList.toggle(LOCK_CLASS, modalOpen);
}

export default class Popup {
    /** Dialogs we are closing on purpose; anything else closing a locked one is undone. */
    private static readonly closing = new WeakSet<HTMLDialogElement>();
    private static bound = false;
    private drag: Drag | null = null;

    constructor() {
        if (!Popup.bound) {
            Popup.bound = true;
            this.bind();
        }
        for (const dialog of document.querySelectorAll<HTMLDialogElement>(`${SELECTOR}[data-bs-popup-auto]`)) {
            Popup.show(dialog);
        }
    }

    public static open(id: string): void {
        const dialog = find(id);
        if (dialog !== null) {
            Popup.show(dialog);
        }
    }

    public static close(id: string): void {
        const dialog = find(id);
        if (dialog !== null) {
            Popup.hide(dialog);
        }
    }

    private static show(dialog: HTMLDialogElement): void {
        if (dialog.open) {
            return;
        }
        if (isModal(dialog)) {
            dialog.showModal();
        } else {
            dialog.show();
        }
        syncScrollLock();
    }

    private static hide(dialog: HTMLDialogElement): void {
        if (!dialog.open) {
            return;
        }
        Popup.closing.add(dialog);
        dialog.close();
    }

    private bind(): void {
        document.addEventListener('click', (event) => {
            this.onClick(event);
        });
        // `cancel` and `close` do not bubble, so catch them on the way down.
        document.addEventListener(
            'cancel',
            (event) => {
                Popup.onCancel(event);
            },
            true
        );
        document.addEventListener(
            'close',
            (event) => {
                Popup.onClose(event);
            },
            true
        );
        document.addEventListener('pointerdown', (event) => {
            this.onPointerDown(event);
        });
        document.addEventListener('pointermove', (event) => {
            this.onPointerMove(event);
        });
        document.addEventListener('pointerup', () => {
            this.onPointerEnd();
        });
        document.addEventListener('pointercancel', () => {
            this.onPointerEnd();
        });
    }

    private onClick(event: MouseEvent): void {
        const target = event.target;
        if (!(target instanceof Element)) {
            return;
        }
        const opener = target.closest<HTMLElement>('[data-bs-popup-open]');
        if (opener !== null) {
            Popup.open(opener.dataset.bsPopupOpen ?? '');
            return;
        }
        const dialog = target.closest<HTMLDialogElement>(SELECTOR);
        if (dialog === null) {
            return;
        }
        if (target.closest('[data-bs-popup-close]') !== null) {
            Popup.hide(dialog);
            return;
        }
        // A click that lands on the dialog itself is a click on its backdrop.
        if (target === dialog && isModal(dialog) && !isLocked(dialog)) {
            Popup.hide(dialog);
        }
    }

    private static onCancel(event: Event): void {
        const dialog = event.target;
        if (dialog instanceof HTMLDialogElement && dialog.matches(SELECTOR) && isLocked(dialog)) {
            event.preventDefault();
        }
    }

    private static onClose(event: Event): void {
        const dialog = event.target;
        if (!(dialog instanceof HTMLDialogElement) || !dialog.matches(SELECTOR)) {
            return;
        }
        const onPurpose = Popup.closing.delete(dialog);
        dialog.style.transform = '';
        // Browsers let a second Esc through a prevented `cancel`; a locked popup comes straight back.
        if (!onPurpose && isLocked(dialog)) {
            Popup.show(dialog);
            return;
        }
        syncScrollLock();
    }

    private onPointerDown(event: PointerEvent): void {
        const target = event.target;
        if (!(target instanceof Element) || target.closest('[data-bs-popup-drag]') === null) {
            return;
        }
        const dialog = target.closest<HTMLDialogElement>(SELECTOR);
        if (dialog === null || isLocked(dialog)) {
            return;
        }
        this.drag = { dialog, startY: event.clientY, distance: 0 };
    }

    private onPointerMove(event: PointerEvent): void {
        if (this.drag === null) {
            return;
        }
        this.drag.distance = Math.max(0, event.clientY - this.drag.startY);
        this.drag.dialog.style.transform = `translateY(${String(this.drag.distance)}px)`;
    }

    private onPointerEnd(): void {
        if (this.drag === null) {
            return;
        }
        const { dialog, distance } = this.drag;
        this.drag = null;
        dialog.style.transform = '';
        if (distance >= SWIPE_CLOSE_PX) {
            Popup.hide(dialog);
        }
    }
}
