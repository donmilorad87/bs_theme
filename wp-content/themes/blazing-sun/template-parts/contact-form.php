<?php
/**
 * Template Part: Contact Form
 *
 * Renders a dynamic contact form based on CPT configuration.
 *
 * @package BlazingSun
 */

assert( function_exists( 'esc_html__' ), 'esc_html__ must exist' );
assert( function_exists( 'esc_attr__' ), 'esc_attr__ must exist' );

$form = isset( $args['form'] ) && is_array( $args['form'] ) ? $args['form'] : array();

if ( empty( $form ) ) {
	return;
}

$fields   = isset( $form['fields'] ) && is_array( $form['fields'] ) ? $form['fields'] : array();
$settings = isset( $form['settings'] ) && is_array( $form['settings'] ) ? $form['settings'] : array();

if ( empty( $fields ) ) {
	return;
}

$form_id         = isset( $form['id'] ) ? absint( $form['id'] ) : 0;
$rest_url        = esc_url( rest_url( 'blazing-sun-auth/v1' ) );
$nonce           = wp_create_nonce( 'wp_rest' );
$captcha_enabled = ! empty( $settings['captcha_enabled'] );
$uploads_enabled = isset( $settings['file_uploads']['enabled'] ) && $settings['file_uploads']['enabled'];
$upload_storage  = isset( $settings['file_uploads']['storage'] ) ? $settings['file_uploads']['storage'] : 'WordPress';
$has_file_field  = false;

foreach ( $fields as $field ) {
	if ( isset( $field['type'] ) && 'file' === $field['type'] ) {
		$has_file_field = true;
		break;
	}
}

$bs_form_user       = wp_get_current_user();
$bs_form_user_name  = ( $bs_form_user && $bs_form_user->ID > 0 ) ? trim( $bs_form_user->first_name . ' ' . $bs_form_user->last_name ) : '';
$bs_form_user_email = ( $bs_form_user && $bs_form_user->ID > 0 ) ? $bs_form_user->user_email : '';
?>
<form class="bs-cf bs-w100"
		id="bs_contact_form_<?php echo esc_attr( $form_id ); ?>"
		data-form-id="<?php echo esc_attr( $form_id ); ?>"
		data-rest-url="<?php echo esc_url( $rest_url ); ?>"
		data-nonce="<?php echo esc_attr( $nonce ); ?>"
		data-captcha-enabled="<?php echo esc_attr( $captcha_enabled ? '1' : '0' ); ?>"
		data-uploads-enabled="<?php echo esc_attr( $uploads_enabled ? '1' : '0' ); ?>"
		data-upload-storage="<?php echo esc_attr( $upload_storage ); ?>"
		<?php echo $has_file_field ? 'enctype="multipart/form-data"' : ''; ?>
		novalidate
		role="form"
		aria-label="<?php esc_attr_e( 'Contact form', 'blazing-sun' ); ?>">

	<input type="hidden" name="form_id" value="<?php echo esc_attr( $form_id ); ?>">

	<div class="bs-cf-msgs bs-mb16" role="alert" aria-live="polite"></div>

	<?php
	foreach ( $fields as $field ) :
		if ( ! is_array( $field ) ) {
			continue;
		}

		$bs_type     = isset( $field['type'] ) ? $field['type'] : 'text';
		$name        = isset( $field['name'] ) ? $field['name'] : '';
		$label       = isset( $field['label'] ) ? $field['label'] : $name;
		$placeholder = isset( $field['placeholder'] ) ? $field['placeholder'] : '';
		$required    = ! empty( $field['required'] );
		$options     = isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array();
		$conditions  = isset( $field['conditions'] ) && is_array( $field['conditions'] ) ? $field['conditions'] : array();
		$min         = isset( $field['min'] ) ? $field['min'] : '';
		$max         = isset( $field['max'] ) ? $field['max'] : '';
		$step        = isset( $field['step'] ) ? $field['step'] : '';
		$default     = isset( $field['default'] ) ? $field['default'] : '';
		$accept      = isset( $field['accept'] ) ? $field['accept'] : '';

		if ( '' === $name ) {
			continue;
		}

		if ( '' === $default ) {
			if ( 'name' === $name && '' !== $bs_form_user_name ) {
				$default = $bs_form_user_name;
			}
			if ( 'email' === $name && '' !== $bs_form_user_email ) {
				$default = $bs_form_user_email;
			}
		}

		$wrapper_attrs = array(
			'class'           => 'bs-cf-f bs-mb16',
			'data-field-name' => $name,
			'data-field-type' => $bs_type,
			'data-required'   => $required ? '1' : '0',
		);
		if ( 'file' === $bs_type && '' !== $accept ) {
			$wrapper_attrs['data-accept'] = $accept;
		}

		if ( ! empty( $conditions['enabled'] ) && ! empty( $conditions['rules'] ) ) {
			$wrapper_attrs['data-conditions'] = wp_json_encode( $conditions );
		}

		if ( 'hidden' === $bs_type ) :
			?>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $default ); ?>">
			<?php
			continue;
		endif;
		?>
		<div
		<?php
		foreach ( $wrapper_attrs as $attr_key => $attr_val ) {
			printf( ' %s="%s"', esc_attr( sanitize_key( $attr_key ) ), esc_attr( $attr_val ) );
		}
		?>
		>
			<label for="bs-contact-<?php echo esc_attr( $name ); ?>" class="bs-cf-l bs-db bs-fs14 bs-mb4">
				<?php echo esc_html( $label ); ?>
				<?php
				if ( $required ) :
					?>
					<span aria-hidden="true">*</span><?php endif; ?>
			</label>

			<?php if ( 'textarea' === $bs_type ) : ?>
				<textarea id="bs-contact-<?php echo esc_attr( $name ); ?>"
							name="<?php echo esc_attr( $name ); ?>"
							class="bs-cf-i bs-cf-i-t bs-db bs-fs14"
							rows="5"
							<?php echo $required ? 'required aria-required="true"' : ''; ?>
							placeholder="<?php echo esc_attr( $placeholder ); ?>"><?php echo esc_textarea( $default ); ?></textarea>
			<?php elseif ( 'select' === $bs_type ) : ?>
				<select id="bs-contact-<?php echo esc_attr( $name ); ?>"
						name="<?php echo esc_attr( $name ); ?>"
						class="bs-cf-i bs-db bs-fs14"
						<?php echo $required ? 'required aria-required="true"' : ''; ?>>
					<?php
					foreach ( $options as $option ) :
						$opt_value = isset( $option['value'] ) ? $option['value'] : '';
						$opt_label = isset( $option['label'] ) ? $option['label'] : $opt_value;
						?>
						<option value="<?php echo esc_attr( $opt_value ); ?>"<?php echo ( (string) $opt_value === (string) $default ) ? ' selected' : ''; ?>>
							<?php echo esc_html( $opt_label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			<?php elseif ( 'radio' === $bs_type ) : ?>
				<div class="bs-cf-opts bs-df bs-fdc">
					<?php
					foreach ( $options as $index => $option ) :
						$opt_value = isset( $option['value'] ) ? $option['value'] : '';
						$opt_label = isset( $option['label'] ) ? $option['label'] : $opt_value;
						$opt_id    = 'bs-contact-' . $name . '-' . $index;
						?>
						<label for="<?php echo esc_attr( $opt_id ); ?>" class="bs-cf-op bs-df bs-aic">
							<input type="radio"
									id="<?php echo esc_attr( $opt_id ); ?>"
									name="<?php echo esc_attr( $name ); ?>"
									value="<?php echo esc_attr( $opt_value ); ?>"
									<?php echo ( (string) $opt_value === (string) $default ) ? 'checked' : ''; ?>
									<?php echo $required ? 'required aria-required="true"' : ''; ?>
							>
							<span><?php echo esc_html( $opt_label ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
				<?php
			elseif ( 'checkbox_group' === $bs_type ) :
				$defaults = is_array( $default ) ? $default : array_filter( array_map( 'trim', explode( ',', (string) $default ) ) );
				?>
				<div class="bs-cf-opts bs-df bs-fdc">
					<?php
					foreach ( $options as $index => $option ) :
						$opt_value  = isset( $option['value'] ) ? $option['value'] : '';
						$opt_label  = isset( $option['label'] ) ? $option['label'] : $opt_value;
						$opt_id     = 'bs-contact-' . $name . '-' . $index;
						$is_checked = in_array( (string) $opt_value, $defaults, true );
						?>
						<label for="<?php echo esc_attr( $opt_id ); ?>" class="bs-cf-op bs-df bs-aic">
							<input type="checkbox"
									id="<?php echo esc_attr( $opt_id ); ?>"
									name="<?php echo esc_attr( $name ); ?>[]"
									value="<?php echo esc_attr( $opt_value ); ?>"
									<?php echo $is_checked ? 'checked' : ''; ?>
							>
							<span><?php echo esc_html( $opt_label ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
			<?php elseif ( 'checkbox' === $bs_type ) : ?>
				<label class="bs-cf-op bs-df bs-aic">
					<input type="checkbox"
							id="bs-contact-<?php echo esc_attr( $name ); ?>"
							name="<?php echo esc_attr( $name ); ?>"
							value="1"
							<?php echo ( '1' === (string) $default || 'true' === (string) $default ) ? 'checked' : ''; ?>
							<?php echo $required ? 'required aria-required="true"' : ''; ?>>
					<span><?php echo esc_html( $placeholder ? $placeholder : $label ); ?></span>
				</label>
			<?php elseif ( 'range' === $bs_type ) : ?>
				<input type="range"
						id="bs-contact-<?php echo esc_attr( $name ); ?>"
						name="<?php echo esc_attr( $name ); ?>"
						class="bs-cf-i bs-cf-i-r bs-db bs-fs14"
						value="<?php echo esc_attr( $default ); ?>"
						<?php echo '' !== $min ? 'min="' . esc_attr( $min ) . '"' : ''; ?>
						<?php echo '' !== $max ? 'max="' . esc_attr( $max ) . '"' : ''; ?>
						<?php echo '' !== $step ? 'step="' . esc_attr( $step ) . '"' : ''; ?>
						<?php echo $required ? 'required aria-required="true"' : ''; ?>>
			<?php elseif ( 'file' === $bs_type ) : ?>
				<input type="file"
						id="bs-contact-<?php echo esc_attr( $name ); ?>"
						name="<?php echo esc_attr( $name ); ?>"
						class="bs-cf-i bs-db bs-fs14"
						<?php echo '' !== $accept ? 'accept="' . esc_attr( $accept ) . '"' : ''; ?>
						<?php echo $required ? 'required aria-required="true"' : ''; ?>>
				<div class="bs-cf-fp bs-df bs-fdc" data-preview-for="<?php echo esc_attr( $name ); ?>" aria-live="polite">
					<div class="bs-cf-fp-ph bs-fs12"><?php esc_html_e( 'Preview will appear here.', 'blazing-sun' ); ?></div>
					<img class="bs-cf-fp-img bs-dn" alt="" loading="lazy">
					<video class="bs-cf-fp-vid bs-dn" controls playsinline></video>
					<span class="bs-cf-fp-nm bs-fs12 bs-dn"></span>
				</div>
			<?php else : ?>
				<input type="<?php echo esc_attr( $bs_type ); ?>"
						id="bs-contact-<?php echo esc_attr( $name ); ?>"
						name="<?php echo esc_attr( $name ); ?>"
						class="bs-cf-i bs-db bs-fs14"
						value="<?php echo esc_attr( $default ); ?>"
						<?php echo '' !== $placeholder ? 'placeholder="' . esc_attr( $placeholder ) . '"' : ''; ?>
						<?php echo '' !== $min ? 'min="' . esc_attr( $min ) . '"' : ''; ?>
						<?php echo '' !== $max ? 'max="' . esc_attr( $max ) . '"' : ''; ?>
						<?php echo '' !== $step ? 'step="' . esc_attr( $step ) . '"' : ''; ?>
						<?php echo $required ? 'required aria-required="true"' : ''; ?>>
			<?php endif; ?>
		</div>
	<?php endforeach; ?>

	<?php if ( $captcha_enabled ) : ?>
		<div class="bs-cf-cap bs-mb16">
			<label class="bs-cf-l bs-db bs-fs14 bs-mb4"><?php esc_html_e( 'Captcha', 'blazing-sun' ); ?> <span aria-hidden="true">*</span></label>
			<div class="bs-cf-cap-row bs-df bs-aic bs-mb8">
				<img class="bs-cf-cap-can"
						width="320"
						height="100"
						alt="<?php esc_attr_e( 'Captcha challenge', 'blazing-sun' ); ?>">
				<button type="button" class="bs-cf-cap-ref bs-fs16" aria-label="<?php esc_attr_e( 'Refresh captcha', 'blazing-sun' ); ?>">↻</button>
			</div>
			<input type="text"
					name="captcha_value"
					class="bs-cf-i bs-db bs-fs14"
					placeholder="<?php esc_attr_e( 'Enter the code', 'blazing-sun' ); ?>"
					required
					aria-required="true">
			<?php /* Token and image are fetched by contact-form.ts: the page may be served from the static cache, so a challenge printed here would be shared and stale. */ ?>
			<input type="hidden" name="captcha_token" value="">
		</div>
	<?php endif; ?>

	<?php get_template_part( 'template-parts/gdpr/privacy-notice' ); ?>

	<button type="submit" class="bs-cf-sub bs-dif bs-aic bs-jcc bs-cur-p bs-fs14">
		<span class="bs-cf-sub-text"><?php esc_html_e( 'Send Message', 'blazing-sun' ); ?></span>
	</button>
</form>
