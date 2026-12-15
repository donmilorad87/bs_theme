import { describe, it, expect, beforeEach } from 'vitest';

import Popup from './popup.ts';

// jsdom has no dialog methods; these stand in for the browser's.
HTMLDialogElement.prototype.show = function show() {
    this.open = true;
    this.dataset.mode = 'show';
};
HTMLDialogElement.prototype.showModal = function showModal() {
    this.open = true;
    this.dataset.mode = 'modal';
};
HTMLDialogElement.prototype.close = function close() {
    this.open = false;
    this.dispatchEvent(new Event('close'));
};

function mount(attributes = 'data-bs-popup="center"') {
    document.documentElement.className = '';
    document.body.innerHTML = `
        <button id="opener" data-bs-popup-open="p1"></button>
        <dialog id="p1" class="bs-pop" ${attributes}>
            <div class="bs-pop-bar" data-bs-popup-drag></div>
            <header class="bs-pop-hd"><h2>Title</h2><button id="x" data-bs-popup-close></button></header>
            <div class="bs-pop-bd"><button id="accept" data-bs-popup-close></button></div>
        </dialog>
    `;
    return document.getElementById('p1');
}

const click = (target) => target.dispatchEvent(new MouseEvent('click', { bubbles: true }));
const pointer = (type, target, clientY) => target.dispatchEvent(new MouseEvent(type, { bubbles: true, clientY }));
const locked = () => document.documentElement.classList.contains('bs-pop-lock');

// One instance for the whole file: the listeners sit on document, like on a real page.
new Popup();

describe('Popup', () => {
    let dialog;

    beforeEach(() => {
        dialog = mount();
    });

    it('opens a centred popup as a modal and blocks page scroll', () => {
        click(document.getElementById('opener'));
        expect(dialog.open).toBe(true);
        expect(dialog.dataset.mode).toBe('modal');
        expect(locked()).toBe(true);
    });

    it('closes on the X and gives the scroll back', () => {
        Popup.open('p1');
        click(document.getElementById('x'));
        expect(dialog.open).toBe(false);
        expect(locked()).toBe(false);
    });

    it('closes when the backdrop is clicked, not when the content is', () => {
        Popup.open('p1');
        click(dialog.querySelector('.bs-pop-bd'));
        expect(dialog.open).toBe(true);
        click(dialog);
        expect(dialog.open).toBe(false);
    });

    it('opens a corner popup without a modal backdrop and leaves the page scrollable', () => {
        dialog = mount('data-bs-popup="bottom-left"');
        Popup.open('p1');
        expect(dialog.dataset.mode).toBe('show');
        expect(locked()).toBe(false);
        click(dialog);
        expect(dialog.open).toBe(true);
    });

    it('closes on a downward swipe of the bar past the threshold', () => {
        Popup.open('p1');
        const bar = dialog.querySelector('[data-bs-popup-drag]');
        pointer('pointerdown', bar, 100);
        pointer('pointermove', bar, 140);
        expect(dialog.style.transform).toBe('translateY(40px)');
        pointer('pointermove', bar, 200);
        pointer('pointerup', bar, 200);
        expect(dialog.open).toBe(false);
        expect(dialog.style.transform).toBe('');
    });

    it('snaps back after a short swipe', () => {
        Popup.open('p1');
        const bar = dialog.querySelector('[data-bs-popup-drag]');
        pointer('pointerdown', bar, 100);
        pointer('pointermove', bar, 130);
        pointer('pointerup', bar, 130);
        expect(dialog.open).toBe(true);
        expect(dialog.style.transform).toBe('');
    });

    it('a locked popup ignores Esc, the backdrop and the swipe, and reopens if the browser closes it', () => {
        dialog = mount('data-bs-popup="center" data-bs-popup-locked');
        Popup.open('p1');

        const cancel = new Event('cancel', { cancelable: true });
        dialog.dispatchEvent(cancel);
        expect(cancel.defaultPrevented).toBe(true);

        click(dialog);
        const bar = dialog.querySelector('[data-bs-popup-drag]');
        pointer('pointerdown', bar, 100);
        pointer('pointermove', bar, 300);
        pointer('pointerup', bar, 300);
        expect(dialog.open).toBe(true);

        dialog.close();
        expect(dialog.open).toBe(true);
        expect(locked()).toBe(true);
    });

    it('a locked popup still closes through its own close button', () => {
        dialog = mount('data-bs-popup="center" data-bs-popup-locked');
        Popup.open('p1');
        click(document.getElementById('accept'));
        expect(dialog.open).toBe(false);
        expect(locked()).toBe(false);
    });

    it('opens popups marked auto when the page starts', () => {
        dialog = mount('data-bs-popup="bottom-right" data-bs-popup-auto');
        new Popup();
        expect(dialog.open).toBe(true);
    });

    it('ignores unknown ids', () => {
        expect(() => Popup.open('nope')).not.toThrow();
        expect(() => Popup.close('nope')).not.toThrow();
    });
});
