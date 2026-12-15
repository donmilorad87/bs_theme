/**
 * Navigation — mobile menu toggle, keyboard nav, touch submenus, overflow flip.
 *
 * Handles toggling the navigation menu for small screens, enables TAB key
 * navigation support for dropdown menus, and flips nested sub-menus that
 * would overflow the viewport.
 */

const MAX_MENU_ITEMS = 100;

interface TopLevelEntry {
    readonly li: HTMLElement;
    readonly subMenu: HTMLElement;
}

interface NestedEntry {
    readonly item: HTMLElement;
    readonly subMenu: HTMLElement;
}

interface SavedStyle {
    readonly display: string;
    readonly visibility: string;
    readonly pointerEvents: string;
}

export default class Navigation {
    private readonly container: HTMLElement | null;
    private topLevelItems: NodeListOf<HTMLElement> | null = null;
    private nestedItems: NodeListOf<HTMLElement> | null = null;
    private resizeTimer: ReturnType<typeof setTimeout> | null = null;

    constructor() {
        this.container = document.getElementById('bs-site-navigation');
        if (this.container === null) {
            return;
        }

        const button = this.container.getElementsByTagName('button')[0];
        if (button === undefined) {
            return;
        }

        const menu = this.container.getElementsByTagName('ul')[0];
        if (menu === undefined) {
            button.style.display = 'none';
            return;
        }

        menu.classList.add('nav-menu');

        this.bindMenuToggle();
        this.bindKeyboardFocus();
        this.bindTouchSubmenus();
        this.bindOverflowFlip();
    }

    private bindMenuToggle(): void {
        document.addEventListener('click', (e) => {
            if (!(e.target instanceof HTMLElement)) {
                return;
            }
            const btn = e.target.closest('.bs-nav-tg');
            if (btn === null) {
                return;
            }
            const container = btn.closest('#bs-site-navigation');
            if (container === null) {
                return;
            }
            const isOpen = container.classList.toggle('toggled');
            btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
    }

    private bindKeyboardFocus(): void {
        if (this.container === null) {
            return;
        }
        this.container.addEventListener('focusin', this.handleFocusToggle.bind(this), true);
        this.container.addEventListener('focusout', this.handleFocusToggle.bind(this), true);
    }

    private handleFocusToggle(e: Event): void {
        let el: HTMLElement | null = e.target instanceof HTMLElement ? e.target : null;
        const MAX_DEPTH = 20;
        let depth = 0;

        while (el !== null && !el.classList.contains('nav-menu') && depth < MAX_DEPTH) {
            if (el.tagName.toLowerCase() === 'li') {
                el.classList.toggle('focus');
            }
            el = el.parentElement;
            depth++;
        }
    }

    private bindTouchSubmenus(): void {
        if (!('ontouchstart' in window)) {
            return;
        }

        document.addEventListener(
            'touchstart',
            (e) => {
                if (!(e.target instanceof HTMLElement)) {
                    return;
                }
                const link = e.target.closest<HTMLElement>('.menu-item-has-children > a, .page_item_has_children > a');
                if (link === null) {
                    return;
                }

                const menuItem = link.parentElement;
                if (menuItem === null) {
                    return;
                }

                if (!menuItem.classList.contains('focus')) {
                    e.preventDefault();
                    const parent = menuItem.parentElement;
                    if (parent === null) {
                        return;
                    }
                    const siblings = parent.children;
                    const sibLen = Math.min(siblings.length, MAX_MENU_ITEMS);

                    for (let i = 0; i < sibLen; i++) {
                        const sib = siblings[i];
                        if (menuItem !== sib && sib !== undefined) {
                            sib.classList.remove('focus');
                        }
                    }
                    menuItem.classList.add('focus');
                } else {
                    menuItem.classList.remove('focus');
                }
            },
            false
        );
    }

    private bindOverflowFlip(): void {
        if (this.container === null) {
            return;
        }
        this.topLevelItems = this.container.querySelectorAll<HTMLElement>('.menu > .menu-item-has-children');
        this.nestedItems = this.container.querySelectorAll<HTMLElement>('.sub-menu .menu-item-has-children');

        const nestedLen = Math.min(this.nestedItems.length, MAX_MENU_ITEMS);
        for (let i = 0; i < nestedLen; i++) {
            const item = this.nestedItems[i];
            if (item !== undefined) {
                item.addEventListener('mouseenter', checkNestedOverflow, false);
            }
        }

        this.preCheckOverflow();
        window.addEventListener('resize', () => {
            if (this.resizeTimer !== null) {
                clearTimeout(this.resizeTimer);
            }
            this.resizeTimer = setTimeout(() => {
                this.preCheckOverflow();
            }, 100);
        });
    }

    private preCheckOverflow(): void {
        this.preCheckTopLevel();
        this.preCheckNested();
    }

    private preCheckTopLevel(): void {
        if (this.topLevelItems === null) {
            return;
        }
        const items = this.topLevelItems;
        const len = Math.min(items.length, MAX_MENU_ITEMS);
        const viewportWidth = document.documentElement.clientWidth;

        const entries: TopLevelEntry[] = [];
        for (let i = 0; i < len; i++) {
            const li = items[i];
            if (li === undefined) {
                continue;
            }
            const subMenu = li.querySelector<HTMLElement>(':scope > .sub-menu');
            if (subMenu === null) {
                continue;
            }
            entries.push({ li, subMenu });
        }

        if (entries.length === 0) {
            return;
        }

        const saved: SavedStyle[] = [];
        for (const { subMenu, li } of entries) {
            saved.push({
                display: subMenu.style.display,
                visibility: subMenu.style.visibility,
                pointerEvents: subMenu.style.pointerEvents,
            });
            subMenu.style.display = 'block';
            subMenu.style.visibility = 'hidden';
            subMenu.style.pointerEvents = 'none';
            li.classList.remove('sub-menu--right');
        }

        const rects: DOMRect[] = [];
        for (const { subMenu } of entries) {
            rects.push(subMenu.getBoundingClientRect());
        }

        for (let i = 0; i < entries.length; i++) {
            const entry = entries[i];
            const rect = rects[i];
            const savedStyle = saved[i];
            if (entry === undefined || rect === undefined || savedStyle === undefined) {
                continue;
            }
            if (rect.right > viewportWidth) {
                entry.li.classList.add('sub-menu--right');
            }
            entry.subMenu.style.display = savedStyle.display;
            entry.subMenu.style.visibility = savedStyle.visibility;
            entry.subMenu.style.pointerEvents = savedStyle.pointerEvents;
        }
    }

    private preCheckNested(): void {
        if (this.nestedItems === null || this.container === null) {
            return;
        }
        const items = this.nestedItems;
        const len = Math.min(items.length, MAX_MENU_ITEMS);
        const MAX_DEPTH = 10;
        const viewportWidth = document.documentElement.clientWidth;

        const entries: NestedEntry[] = [];
        for (let i = 0; i < len; i++) {
            const item = items[i];
            if (item === undefined) {
                continue;
            }
            const subMenu = item.querySelector<HTMLElement>(':scope > .sub-menu');
            if (subMenu === null) {
                continue;
            }
            const parent = item.parentElement;
            if (!parent?.classList.contains('sub-menu')) {
                continue;
            }
            entries.push({ item, subMenu });
        }

        if (entries.length === 0) {
            return;
        }

        const hiddenMap = new Map<HTMLElement, SavedStyle>();
        for (const { subMenu } of entries) {
            let el: HTMLElement | null = subMenu;
            let depth = 0;
            while (el !== null && el !== this.container && depth < MAX_DEPTH) {
                if (el.classList.contains('sub-menu') && !hiddenMap.has(el)) {
                    const style = window.getComputedStyle(el);
                    if (style.display === 'none') {
                        hiddenMap.set(el, {
                            display: el.style.display,
                            visibility: el.style.visibility,
                            pointerEvents: el.style.pointerEvents,
                        });
                    }
                }
                el = el.parentElement;
                depth++;
            }
        }

        for (const { item } of entries) {
            item.classList.remove('sub-menu--left');
        }
        for (const el of hiddenMap.keys()) {
            el.style.display = 'block';
            el.style.visibility = 'hidden';
            el.style.pointerEvents = 'none';
        }

        const rects: DOMRect[] = [];
        for (const { subMenu } of entries) {
            rects.push(subMenu.getBoundingClientRect());
        }

        for (let i = 0; i < entries.length; i++) {
            const entry = entries[i];
            const rect = rects[i];
            if (entry === undefined || rect === undefined) {
                continue;
            }
            if (rect.right > viewportWidth) {
                entry.item.classList.add('sub-menu--left');
            }
        }

        for (const [el, savedStyle] of hiddenMap.entries()) {
            el.style.display = savedStyle.display;
            el.style.visibility = savedStyle.visibility;
            el.style.pointerEvents = savedStyle.pointerEvents;
        }
    }
}

function checkNestedOverflow(this: HTMLElement): void {
    const subMenu = this.querySelector<HTMLElement>(':scope > .sub-menu');
    if (subMenu === null) {
        return;
    }
    const parent = this.parentElement;
    if (!parent?.classList.contains('sub-menu')) {
        return;
    }

    this.classList.remove('sub-menu--left');

    const rect = subMenu.getBoundingClientRect();
    const viewportWidth = document.documentElement.clientWidth;

    if (rect.right > viewportWidth) {
        this.classList.add('sub-menu--left');
    } else if (rect.left < 0) {
        this.classList.remove('sub-menu--left');
    }
}
