/**
 * Toast notification system.
 *
 * Displays stacking toast messages (success, warning, error) with
 * auto-dismiss, progress bar, and manual close.
 */

export type ToastType = 'success' | 'warning' | 'error';

export default class Toast {
    public static readonly MAX_TOASTS = 5;
    public static readonly DURATION_MS = 4000;

    public static readonly ICONS: Readonly<Record<ToastType, string>> = {
        success: `<svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
            <circle cx="10" cy="10" r="10" fill="currentColor" opacity="0.15"/>
            <path d="M6 10.5L8.5 13L14 7.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>`,
        warning: `<svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
            <path d="M10 2L1 18H19L10 2Z" fill="currentColor" opacity="0.15" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/>
            <path d="M10 8V12" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
            <circle cx="10" cy="15" r="1" fill="currentColor"/>
        </svg>`,
        error: `<svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
            <circle cx="10" cy="10" r="10" fill="currentColor" opacity="0.15"/>
            <path d="M7 7L13 13M13 7L7 13" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
        </svg>`,
    };

    private container: HTMLDivElement | null = null;
    private readonly toasts: HTMLDivElement[] = [];
    private readonly dismissTimers = new WeakMap<HTMLDivElement, ReturnType<typeof setTimeout>>();

    constructor() {
        this.ensureContainer();
    }

    public show(message: string, type: ToastType): void {
        this.ensureContainer();

        /* Enforce bounded queue */
        if (this.toasts.length >= Toast.MAX_TOASTS) {
            const head = this.toasts[0];
            if (head !== undefined) {
                this.dismiss(head);
            }
        }

        const toast = document.createElement('div');
        toast.className = `bs-toast bs-toast--${type}`;

        const icon = document.createElement('span');
        icon.className = 'bs-toast__icon';
        icon.innerHTML = Toast.ICONS[type];

        const text = document.createElement('span');
        text.className = 'bs-toast__message';
        text.textContent = message;

        const closeBtn = document.createElement('button');
        closeBtn.className = 'bs-toast__close';
        closeBtn.type = 'button';
        closeBtn.setAttribute('aria-label', 'Close notification');
        closeBtn.innerHTML = `<svg width="14" height="14" viewBox="0 0 14 14" fill="none" xmlns="http://www.w3.org/2000/svg">
            <path d="M3 3L11 11M11 3L3 11" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
        </svg>`;
        closeBtn.addEventListener('click', () => {
            this.dismiss(toast);
        });

        const progress = document.createElement('div');
        progress.className = 'bs-toast__progress';

        const progressBar = document.createElement('div');
        progressBar.className = 'bs-toast__progress-bar';
        progress.appendChild(progressBar);

        toast.appendChild(icon);
        toast.appendChild(text);
        toast.appendChild(closeBtn);
        toast.appendChild(progress);

        if (this.container !== null) {
            this.container.appendChild(toast);
        }
        this.toasts.push(toast);

        /* Trigger slide-in */
        requestAnimationFrame(() => {
            toast.classList.add('bs-toast--visible');
            progressBar.style.transition = `width ${String(Toast.DURATION_MS)}ms linear`;
            progressBar.style.width = '0%';
        });

        /* Auto-dismiss */
        this.dismissTimers.set(
            toast,
            setTimeout(() => {
                this.dismiss(toast);
            }, Toast.DURATION_MS)
        );
    }

    public dismiss(toast: HTMLDivElement): void {
        if (toast.parentNode === null) {
            return;
        }

        const timer = this.dismissTimers.get(toast);
        if (timer !== undefined) {
            clearTimeout(timer);
            this.dismissTimers.delete(toast);
        }

        toast.classList.remove('bs-toast--visible');
        toast.classList.add('bs-toast--exiting');

        const idx = this.toasts.indexOf(toast);
        if (idx !== -1) {
            this.toasts.splice(idx, 1);
        }

        setTimeout(() => {
            toast.parentNode?.removeChild(toast);
        }, 300);
    }

    private ensureContainer(): void {
        if (this.container !== null) {
            return;
        }

        this.container = document.createElement('div');
        this.container.className = 'bs-toast-container';
        this.container.setAttribute('aria-live', 'polite');
        this.container.setAttribute('role', 'status');
        document.body.appendChild(this.container);
    }
}
