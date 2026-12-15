/**
 * BS Mega Menu — front-end behaviour (Interactivity API).
 *
 * Context on the <nav>: open (id of the category whose panel is open, 0 = none)
 * and drawer (mobile menu shown). Each category adds its own id.
 */
import { store, getContext, getElement } from '@wordpress/interactivity';

store( 'bs/mega-menu', {
	state: {
		// Same rule as the closure in render.php, which renders the closed state on the server.
		get isOpen() {
			const context = getContext();
			return context.open === context.id;
		},
	},
	actions: {
		toggle() {
			const context = getContext();
			context.open = context.open === context.id ? 0 : context.id;
		},
		toggleDrawer() {
			const context = getContext();
			context.drawer = ! context.drawer;
			context.open = 0;
		},
		closeOnEscape( event ) {
			const context = getContext();
			if ( event.key !== 'Escape' || ( ! context.open && ! context.drawer ) ) {
				return;
			}
			// Focus goes back to what opened the thing being closed.
			const { ref } = getElement();
			const opener = ref.querySelector( context.open ? '.is-open > .bs-mega-menu__trigger' : '.bs-mega-menu__burger' );
			if ( context.open ) {
				context.open = 0;
			} else {
				context.drawer = false;
			}
			if ( opener ) {
				opener.focus();
			}
		},
		closeOnOutsideClick( event ) {
			const { ref } = getElement();
			if ( ref && ! ref.contains( event.target ) ) {
				getContext().open = 0;
			}
		},
	},
} );
