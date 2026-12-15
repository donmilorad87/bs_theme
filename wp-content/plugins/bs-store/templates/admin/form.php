<?php
/**
 * Form of a store screen: settings, or one row of a list (with the lists of its child rows below).
 * Fields are grouped in cards (a field with a "section" key starts a new card), required fields are marked, units
 * sit joined to their input, and the buttons stay in reach in a footer stuck to the bottom of the window.
 *
 * Expects $bs_store: screen, row (null for settings), parent, values, errors, children, notice, back.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\CrudScreen;
use BlazingSun\Store\Admin\SwitchField;
use BlazingSun\Store\Admin\Screens;
use BlazingSun\Store\Admin\Ui\Badge;
use BlazingSun\Store\Admin\Ui\FieldAddon;
use BlazingSun\Store\Admin\Ui\Toolbar;
use BlazingSun\Store\Controller\AdminController;

defined( 'ABSPATH' ) || exit;

$bs_store_screen   = $bs_store['screen'];
$bs_store_row      = $bs_store['row'];
$bs_store_columns  = $bs_store_screen instanceof CrudScreen ? $bs_store_screen->model::definition()['fields'] : array();
$bs_store_errors   = array(
	'required' => __( 'This field is required.', 'bs-store' ),
	'too_long' => __( 'This value is too long.', 'bs-store' ),
	'invalid'  => __( 'This value is not valid.', 'bs-store' ),
);
$bs_store_card     = false;
$bs_store_has_star = false;
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php echo esc_html( $bs_store_screen->title ); ?></h1>
		<?php if ( '' !== $bs_store['back'] ) : ?>
			<div class="bs-admin-header__actions">
				<?php echo Toolbar::button( __( 'Back to list', 'bs-store' ), $bs_store['back'], 'arrow-left-alt' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Toolbar. ?>
			</div>
		<?php endif; ?>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bs-store-form">
		<input type="hidden" name="action" value="<?php echo esc_attr( null === $bs_store_row ? 'bs_store_settings' : 'bs_store_save' ); ?>">
		<input type="hidden" name="screen" value="<?php echo esc_attr( $bs_store_screen->slug ); ?>">
		<input type="hidden" name="id" value="<?php echo esc_attr( (string) ( null === $bs_store_row ? 0 : $bs_store_row->id() ) ); ?>">
		<input type="hidden" name="parent" value="<?php echo esc_attr( (string) $bs_store['parent'] ); ?>">
		<?php wp_nonce_field( $bs_store_screen->slug ); ?>

		<?php foreach ( $bs_store_screen->fields as $bs_store_field => $bs_store_spec ) : ?>
			<?php
			if ( ! $bs_store_card || isset( $bs_store_spec['section'] ) ) {
				echo $bs_store_card ? '</table></div>' : '';
				echo '<div class="bs-admin-section">';
				if ( isset( $bs_store_spec['section'] ) ) {
					echo '<h2>' . esc_html( $bs_store_spec['section'] ) . '</h2>';
				}
				echo '<table class="form-table" role="presentation">';
				$bs_store_card = true;
			}
			foreach ( array( 'prefix', 'suffix' ) as $bs_store_side ) {
				// A unit may be a closure (the default currency's sign), read only when the form is shown.
				if ( ( $bs_store_spec[ $bs_store_side ] ?? '' ) instanceof Closure ) {
					$bs_store_spec[ $bs_store_side ] = (string) ( $bs_store_spec[ $bs_store_side ] )();
				}
			}
			$bs_store_id       = 'bs-store-field-' . strtolower( (string) $bs_store_field );
			$bs_store_value    = $bs_store['values'][ $bs_store_field ];
			$bs_store_error    = $bs_store['errors'][ $bs_store_field ] ?? '';
			$bs_store_help     = '' !== $bs_store_error || isset( $bs_store_spec['help'] ) ? $bs_store_id . '-help' : '';
			$bs_store_required = (bool) ( $bs_store_spec['required'] ?? ( $bs_store_columns[ $bs_store_field ]['required'] ?? false ) );
			$bs_store_has_star = $bs_store_has_star || $bs_store_required;
			$bs_store_desc     = trim( $bs_store_help . ' ' . FieldAddon::describedby( $bs_store_spec, $bs_store_id ) );
			$bs_store_aria     = ( '' !== $bs_store_desc ? ' aria-describedby="' . esc_attr( $bs_store_desc ) . '"' : '' )
				. ( '' !== $bs_store_error ? ' aria-invalid="true"' : '' )
				. ( $bs_store_required ? ' aria-required="true"' : '' );
			?>
			<tr>
				<th scope="row">
					<label for="<?php echo esc_attr( $bs_store_id ); ?>"><?php echo esc_html( $bs_store_spec['label'] ); ?><?php echo $bs_store_required ? '<span class="bs-store-required" aria-hidden="true">*</span>' : ''; ?></label>
				</th>
				<td>
					<?php if ( 'switch' === $bs_store_spec['type'] ) : ?>
						<?php echo SwitchField::html( $bs_store_id, $bs_store_field, '1' === (string) $bs_store_value, $bs_store_help ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in SwitchField. ?>
					<?php elseif ( 'select' === $bs_store_spec['type'] ) : ?>
						<select id="<?php echo esc_attr( $bs_store_id ); ?>" name="<?php echo esc_attr( $bs_store_field ); ?>"<?php echo $bs_store_aria; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_attr() above. ?>>
							<?php foreach ( Screens::options( $bs_store_spec ) as $bs_store_option => $bs_store_label ) : ?>
								<option value="<?php echo esc_attr( (string) $bs_store_option ); ?>" <?php selected( (string) $bs_store_option, $bs_store_value ); ?>><?php echo esc_html( $bs_store_label ); ?></option>
							<?php endforeach; ?>
						</select>
					<?php elseif ( 'textarea' === $bs_store_spec['type'] ) : ?>
						<textarea id="<?php echo esc_attr( $bs_store_id ); ?>" name="<?php echo esc_attr( $bs_store_field ); ?>" class="large-text" rows="5"<?php echo $bs_store_aria; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_attr() above. ?>><?php echo esc_textarea( $bs_store_value ); ?></textarea>
					<?php elseif ( 'html' === $bs_store_spec['type'] ) : ?>
						<?php
						wp_editor(
							$bs_store_value,
							str_replace( '-', '_', $bs_store_id ),
							array(
								'textarea_name' => $bs_store_field,
								'textarea_rows' => 8,
								'media_buttons' => false,
							)
						);
						?>
					<?php elseif ( 'multiselect' === $bs_store_spec['type'] ) : ?>
						<fieldset id="<?php echo esc_attr( $bs_store_id ); ?>" class="bs-store-checklist">
							<legend class="screen-reader-text"><?php echo esc_html( $bs_store_spec['label'] ); ?></legend>
							<?php foreach ( Screens::options( $bs_store_spec ) as $bs_store_option => $bs_store_label ) : ?>
								<label><input type="checkbox" name="<?php echo esc_attr( $bs_store_field ); ?>[]" value="<?php echo esc_attr( (string) $bs_store_option ); ?>" <?php checked( in_array( (int) $bs_store_option, $bs_store_value, true ) ); ?>> <?php echo esc_html( $bs_store_label ); ?></label>
							<?php endforeach; ?>
						</fieldset>
					<?php elseif ( 'media' === $bs_store_spec['type'] ) : ?>
						<span data-bs-store-media>
							<input type="hidden" id="<?php echo esc_attr( $bs_store_id ); ?>" name="<?php echo esc_attr( $bs_store_field ); ?>" value="<?php echo esc_attr( $bs_store_value ); ?>">
							<span data-bs-store-media-preview><?php echo wp_kses_post( (int) $bs_store_value > 0 ? wp_get_attachment_image( (int) $bs_store_value, 'thumbnail', true ) : '' ); ?></span>
							<button type="button" class="button" data-bs-store-media-choose><?php esc_html_e( 'Choose file', 'bs-store' ); ?></button>
							<button type="button" class="button button-link-delete" data-bs-store-media-remove><?php esc_html_e( 'Remove', 'bs-store' ); ?></button>
						</span>
					<?php elseif ( 'color' === $bs_store_spec['type'] ) : ?>
						<span class="bs-store-color">
							<input type="color" id="<?php echo esc_attr( $bs_store_id ); ?>" name="<?php echo esc_attr( $bs_store_field ); ?>" value="<?php echo esc_attr( (string) ( sanitize_hex_color( (string) $bs_store_value ) ?? '#000000' ) ); ?>"<?php echo $bs_store_aria; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_attr() above. ?>>
							<?php
							$bs_store_name = $bs_store_screen->fields['name'] ?? null;
							if ( null !== $bs_store_row && null !== $bs_store_name ) {
								// Preview of the label as the lists show it.
								echo Badge::status( (string) $bs_store['values']['name'], (string) $bs_store_value ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Badge.
							}
							?>
						</span>
					<?php elseif ( 'date' === $bs_store_spec['type'] || 'datetime' === $bs_store_spec['type'] ) : ?>
						<input type="<?php echo esc_attr( 'date' === $bs_store_spec['type'] ? 'date' : 'datetime-local' ); ?>" id="<?php echo esc_attr( $bs_store_id ); ?>" name="<?php echo esc_attr( $bs_store_field ); ?>" value="<?php echo esc_attr( '0000' === substr( $bs_store_value, 0, 4 ) ? '' : $bs_store_value ); ?>"<?php echo $bs_store_aria; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_attr() above. ?>>
					<?php else : ?>
						<?php
						$bs_store_input = '<input type="' . esc_attr( $bs_store_spec['type'] ) . '" id="' . esc_attr( $bs_store_id ) . '" name="' . esc_attr( $bs_store_field ) . '" class="regular-text" value="' . esc_attr( $bs_store_value ) . '"' . ( 'number' === $bs_store_spec['type'] ? ' step="any"' : '' ) . $bs_store_aria . '>';
						echo FieldAddon::wrap( $bs_store_input, $bs_store_id, (string) ( $bs_store_spec['prefix'] ?? '' ), (string) ( $bs_store_spec['suffix'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part escaped above or in FieldAddon.
						?>
					<?php endif; ?>
					<?php if ( '' !== $bs_store_help ) : ?>
						<p class="description" id="<?php echo esc_attr( $bs_store_help ); ?>">
							<?php if ( '' !== $bs_store_error ) : ?>
								<strong class="bs-admin-pill bs-store-field-error"><?php echo esc_html( $bs_store_errors[ $bs_store_error ] ?? $bs_store_errors['invalid'] ); ?></strong>
							<?php endif; ?>
							<?php echo esc_html( $bs_store_spec['help'] ?? '' ); ?>
						</p>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		<?php echo $bs_store_card ? '</table></div>' : ''; ?>

		<div class="bs-store-form-footer">
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'bs-store' ); ?></button>
			<?php if ( null !== $bs_store_row ) : ?>
				<button type="submit" class="button" name="bs_store_stay" value="1"><?php esc_html_e( 'Save and stay', 'bs-store' ); ?></button>
			<?php endif; ?>
			<?php if ( '' !== $bs_store['back'] ) : ?>
				<a class="button bs-store-form-footer__cancel" href="<?php echo esc_url( $bs_store['back'] ); ?>"><?php esc_html_e( 'Cancel', 'bs-store' ); ?></a>
			<?php endif; ?>
			<?php if ( $bs_store_has_star ) : ?>
				<span class="bs-store-form-footer__note"><span aria-hidden="true">*</span> <?php esc_html_e( 'Required field', 'bs-store' ); ?></span>
			<?php endif; ?>
		</div>
	</form>

	<?php foreach ( $bs_store['children'] as $bs_store_child ) : ?>
		<?php
		$bs_store_add = AdminController::screen_url(
			$bs_store_child['child'],
			array(
				'action' => 'new',
				'parent' => $bs_store_row->id(),
			)
		);
		?>
		<div class="bs-admin-section">
			<h2 class="bs-store-list__title"><?php echo esc_html( $bs_store_child['child']->title ); ?></h2>
			<p><?php echo Toolbar::button( __( 'Add new', 'bs-store' ), $bs_store_add, 'plus-alt2' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Toolbar. ?></p>
			<?php $bs_store_child['table']->display(); ?>
		</div>
	<?php endforeach; ?>
</div>
