/**
 * BS Team Members — frontend (WordPress Interactivity API).
 *
 * - The button shows the hidden members and hides them again.
 * - The last tile of every row is marked so its popup opens the other way.
 * - Each block on a page has its own state (data-wp-context).
 */
import { store, getContext, getElement } from '@wordpress/interactivity';

const MAX_MEMBERS = 200;

function markLastOfRow(block) {
    const members = block.querySelectorAll('.team-member');
    const count = Math.min(members.length, MAX_MEMBERS);
    let previous = null;
    let previousTop = 0;

    for (let i = 0; i < count; i++) {
        const top = Math.round(members[i].getBoundingClientRect().top);
        members[i].classList.remove('team-member--last-of-row');
        if (previous !== null && top !== previousTop) {
            previous.classList.add('team-member--last-of-row');
        }
        previous = members[i];
        previousTop = top;
    }
    if (previous !== null) {
        previous.classList.add('team-member--last-of-row');
    }
}

store('blazing-sun/team-members', {
    actions: {
        toggle() {
            const context = getContext();
            context.expanded = !context.expanded;
        },
    },
    callbacks: {
        /* Runs on load, on resize, and again whenever `expanded` changes. */
        markRows() {
            const { expanded } = getContext();
            const { ref } = getElement();
            if (ref === null || typeof expanded !== 'boolean') {
                return;
            }
            /* Measure after the browser has laid out the new state. */
            window.requestAnimationFrame(() => markLastOfRow(ref));
        },
    },
});
