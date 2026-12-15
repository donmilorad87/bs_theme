<?php
/**
 * Post edit screen box: the author and the fact checker of this page.
 *
 * Expects $bs_authors: settings, people (field name → label, chosen, default, options), nonce_action, nonce_field, settings_url.
 *
 * @package BlazingSun\Authors
 */

defined( 'ABSPATH' ) || exit;

wp_nonce_field( $bs_authors['nonce_action'], $bs_authors['nonce_field'] );
?>
<?php foreach ( $bs_authors['people'] as $bs_authors_field => $bs_authors_person ) : ?>
	<p>
		<label for="<?php echo esc_attr( $bs_authors_field ); ?>"><strong><?php echo esc_html( $bs_authors_person['label'] ); ?></strong></label>
		<select id="<?php echo esc_attr( $bs_authors_field ); ?>" name="<?php echo esc_attr( $bs_authors_field ); ?>" class="widefat">
			<option value="0">
				<?php
				if ( null === $bs_authors_person['default'] ) {
					esc_html_e( 'Default (none set)', 'bs-authors' );
				} else {
					/* translators: %s: name of the default author or fact checker. */
					echo esc_html( sprintf( __( 'Default (%s)', 'bs-authors' ), $bs_authors_person['default']->get_name() ) );
				}
				?>
			</option>
			<?php foreach ( $bs_authors_person['options'] as $bs_authors_option ) : ?>
				<option value="<?php echo esc_attr( (string) $bs_authors_option->get_id() ); ?>" <?php selected( $bs_authors_person['chosen'], $bs_authors_option->get_id() ); ?>><?php echo esc_html( $bs_authors_option->get_name() ); ?></option>
			<?php endforeach; ?>
		</select>
	</p>
<?php endforeach; ?>
<?php if ( ! $bs_authors['settings']['show_fact_checker'] ) : ?>
	<p class="description"><?php esc_html_e( 'Fact checkers are switched off in the BS Authors settings and are not shown on the site.', 'bs-authors' ); ?></p>
<?php endif; ?>
<?php if ( current_user_can( 'manage_options' ) ) : ?>
	<p><a href="<?php echo esc_url( $bs_authors['settings_url'] ); ?>"><?php esc_html_e( 'Change the defaults', 'bs-authors' ); ?></a></p>
<?php endif; ?>
