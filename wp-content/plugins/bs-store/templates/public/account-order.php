<?php
/**
 * "My account" order detail: the order, invoice, reorder, message to the shop, return request.
 *
 * $args: see Service\AccountPages::view() (order, returnable, reorder, form).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_order = (array) $args['order'];
$bs_store_form  = (array) $args['form'];
$bs_store_error = static fn( string $action, string $key ): string => $action === $bs_store_form['action'] ? (string) ( $bs_store_form['errors'][ $key ] ?? '' ) : '';
$bs_store_typed = static fn( string $action, string $key ): string => $action === $bs_store_form['action'] && is_scalar( $bs_store_form['input'][ $key ] ?? null ) ? (string) $bs_store_form['input'][ $key ] : '';
?>
<p class="bs-store-account__actions">
	<a href="<?php echo esc_url( bs_store_links()->my_account( 'orders' ) ); ?>"><?php esc_html_e( 'Back to your orders', 'bs-store' ); ?></a>
	<?php if ( '' !== $bs_store_order['invoice'] ) : ?>
		<a class="bs-store-button bs-store-button--secondary" href="<?php echo esc_url( $bs_store_order['invoice'] ); ?>"><?php esc_html_e( 'Download the invoice (PDF)', 'bs-store' ); ?></a>
	<?php endif; ?>
</p>
<?php if ( $args['reorder'] ) : ?>
	<form method="post" class="bs-store-form bs-store-inline-form" data-bs-store-form="account/reorder">
		<?php
		bs_store_template_part(
			'form-hidden',
			array(
				'action' => 'reorder',
				'form'   => $bs_store_form,
			)
		);
		?>
		<input type="hidden" name="id_order" value="<?php echo esc_attr( (string) $bs_store_order['id_order'] ); ?>">
		<button type="submit" class="bs-store-button bs-store-button--secondary"><?php esc_html_e( 'Order again', 'bs-store' ); ?></button>
	</form>
<?php endif; ?>

<?php
bs_store_template_part(
	'order-detail',
	array(
		'order'         => $bs_store_order,
		'heading_level' => 2,
	)
);
?>

<section class="bs-store-section" aria-labelledby="bs-store-message-title">
	<h2 class="bs-store-section__title" id="bs-store-message-title"><?php esc_html_e( 'Write to us about this order', 'bs-store' ); ?></h2>
	<form method="post" class="bs-store-form" data-bs-store-form="account/message" novalidate>
		<?php
		bs_store_template_part(
			'form-hidden',
			array(
				'action' => 'message',
				'form'   => $bs_store_form,
			)
		);
		?>
		<input type="hidden" name="id_order" value="<?php echo esc_attr( (string) $bs_store_order['id_order'] ); ?>">
		<?php
		bs_store_template_part(
			'field',
			array(
				'name'     => 'message',
				'id'       => 'bs-store-order-message',
				'label'    => __( 'Your message', 'bs-store' ),
				'type'     => 'textarea',
				'required' => true,
				'value'    => $bs_store_typed( 'message', 'message' ),
				'error'    => $bs_store_error( 'message', 'message' ),
				'attrs'    => array( 'maxlength' => '1600' ),
			)
		);
		?>
		<button type="submit" class="bs-store-button"><?php esc_html_e( 'Send', 'bs-store' ); ?></button>
	</form>
</section>

<?php if ( array() !== $args['returnable'] ) : ?>
	<section class="bs-store-section" aria-labelledby="bs-store-return-title">
		<h2 class="bs-store-section__title" id="bs-store-return-title"><?php esc_html_e( 'Return products', 'bs-store' ); ?></h2>
		<form method="post" class="bs-store-form" data-bs-store-form="account/return" novalidate>
			<?php
			bs_store_template_part(
				'form-hidden',
				array(
					'action' => 'return',
					'form'   => $bs_store_form,
				)
			);
			?>
			<input type="hidden" name="id_order" value="<?php echo esc_attr( (string) $bs_store_order['id_order'] ); ?>">
			<fieldset aria-describedby="bs-store-return-error">
				<legend><?php esc_html_e( 'How many of each product do you want to send back?', 'bs-store' ); ?></legend>
				<?php foreach ( $args['returnable'] as $bs_store_id => $bs_store_line ) : ?>
					<?php
					bs_store_template_part(
						'field',
						array(
							'name'      => 'quantities[' . $bs_store_id . ']',
							'id'        => 'bs-store-return-' . $bs_store_id,
							'label'     => $bs_store_line['name'],
							'type'      => 'number',
							'value'     => '0',
							'error_key' => 'quantities-' . $bs_store_id,
							'attrs'     => array(
								'min'       => '0',
								'max'       => (string) $bs_store_line['max'],
								'inputmode' => 'numeric',
							),
						)
					);
					?>
				<?php endforeach; ?>
				<p class="bs-store-field__error" id="bs-store-return-error" data-bs-store-error="quantities"<?php echo '' === $bs_store_error( 'return', 'quantities' ) ? ' hidden' : ''; ?>><?php echo esc_html( $bs_store_error( 'return', 'quantities' ) ); ?></p>
			</fieldset>
			<?php
			bs_store_template_part(
				'field',
				array(
					'name'  => 'question',
					'id'    => 'bs-store-return-question',
					'label' => __( 'Why are you returning them?', 'bs-store' ),
					'type'  => 'textarea',
					'value' => $bs_store_typed( 'return', 'question' ),
					'attrs' => array( 'maxlength' => '1600' ),
				)
			);
			?>
			<button type="submit" class="bs-store-button"><?php esc_html_e( 'Ask for a return', 'bs-store' ); ?></button>
		</form>
	</section>
<?php endif; ?>
