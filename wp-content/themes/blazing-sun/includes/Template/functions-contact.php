<?php
/**
 * Contact template functions — global wrapper functions.
 *
 * Thin backward-compatible wrappers that delegate to BS_Contact.
 *
 * @package BlazingSun
 */

use BlazingSun\Template\Contact;

/**
 * Gather all data needed by the contact page template.
 *
 * @return array
 */
function bs_get_contact_template_data(): array {
	return Contact::instance()->get_contact_template_data();
}

/**
 * Render the Contact / Reach Us section.
 */
function bs_render_contact_section(): void {
	Contact::instance()->render_contact_section();
}

/**
 * Render social icons markup.
 *
 * @param array<int, array<string, mixed>> $networks Array of network entries.
 */
function bs_render_social_icons_markup( array $networks ): void {
	Contact::instance()->render_social_icons_markup( $networks );
}
