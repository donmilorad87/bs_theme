/**
 * Language Switcher.
 *
 * Handles toggle, outside-click close, keyboard navigation
 * (Enter/Space open, Escape close, Arrow keys navigate).
 */

export default class LanguageSwitcher {
    private readonly switcher: HTMLElement | null;
    private readonly toggle: HTMLElement | null = null;
    private readonly dropdown: HTMLElement | null = null;
    private readonly items: NodeListOf<HTMLElement> = document.createDocumentFragment()
        .childNodes as unknown as NodeListOf<HTMLElement>;
    private isOpen = false;

    constructor() {
        this.switcher = document.querySelector<HTMLElement>('.bs-ls');
        if (this.switcher === null) {
            return;
        }

        this.toggle = this.switcher.querySelector<HTMLElement>('.bs-ls-tg');
        this.dropdown = this.switcher.querySelector<HTMLElement>('.bs-ls-dd');
        this.items = this.switcher.querySelectorAll<HTMLElement>('.bs-ls-lk');

        this.bindEvents();
    }

    private bindEvents(): void {
        if (this.toggle === null) {
            return;
        }

        this.toggle.addEventListener('click', (e) => {
            e.preventDefault();
            this.toggleDropdown();
        });

        document.addEventListener('click', (e) => {
            if (
                this.isOpen &&
                e.target instanceof Node &&
                this.switcher !== null &&
                !this.switcher.contains(e.target)
            ) {
                this.close();
            }
        });

        this.toggle.addEventListener('keydown', (e) => {
            if (e instanceof KeyboardEvent) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    this.toggleDropdown();
                } else if (e.key === 'Escape') {
                    this.close();
                }
            }
        });

        this.dropdown?.addEventListener('keydown', (e) => {
            if (e instanceof KeyboardEvent) {
                this.handleDropdownKeydown(e);
            }
        });
    }

    private toggleDropdown(): void {
        if (this.isOpen) {
            this.close();
        } else {
            this.open();
        }
    }

    private open(): void {
        if (this.switcher === null) {
            return;
        }
        this.isOpen = true;
        this.switcher.classList.add('bs-ls-open');
        this.toggle?.setAttribute('aria-expanded', 'true');

        if (this.items.length > 0) {
            this.items[0]?.focus();
        }
    }

    private close(): void {
        if (this.switcher === null) {
            return;
        }
        this.isOpen = false;
        this.switcher.classList.remove('bs-ls-open');
        this.toggle?.setAttribute('aria-expanded', 'false');
    }

    private handleDropdownKeydown(e: KeyboardEvent): void {
        const focusable = Array.from(this.items);
        const current = document.activeElement;
        const idx = current instanceof HTMLElement ? focusable.indexOf(current) : -1;

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            const next = (idx + 1) % focusable.length;
            focusable[next]?.focus();
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            const prev = (idx - 1 + focusable.length) % focusable.length;
            focusable[prev]?.focus();
        } else if (e.key === 'Escape') {
            this.close();
            this.toggle?.focus();
        }
    }
}
