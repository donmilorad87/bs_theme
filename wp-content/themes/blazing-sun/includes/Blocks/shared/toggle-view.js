/**
 * Open / close behaviour shared by library blocks (WordPress Interactivity API).
 *
 * Markup: an element with data-wp-context='{"open":false}' holding a
 * <button data-wp-on--click="actions.toggle" data-wp-bind--aria-expanded="context.open">
 * and a panel with data-wp-bind--hidden="!context.open".
 */
import { store, getContext } from '@wordpress/interactivity';

store('blazing-sun/toggle', {
    actions: {
        toggle() {
            const context = getContext();
            context.open = !context.open;
        },
    },
});
