<?php
/**
 * Cart rule editor: tabs Information, Conditions and Actions (as thirty bees).
 *
 * Expects $bs_store: id, values (column => string), conditions (CartRuleConditions::load()), errors (field => message),
 * tab_errors (tab => field => message), options (CartRuleOptions::all()), labels (picker contents), notice.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Pages\CartRulesPage;
use BlazingSun\Store\Admin\Pages\ProductFields;

defined( 'ABSPATH' ) || exit;

$bs_store_values = $bs_store['values'];
$bs_store_tabs   = array(
	'information' => __( 'Information', 'bs-store' ),
	'conditions'  => __( 'Conditions', 'bs-store' ),
	'actions'     => __( 'Actions', 'bs-store' ),
);
/**
 * Prints a date-and-time row.
 *
 * @param string $label Label.
 * @param string $name  Field name.
 * @param string $value Saved value (Y-m-d H:i:s).
 */
$bs_store_datetime = static function ( string $label, string $name, string $value ): void {
	$value = '' === $value || str_starts_with( $value, '0000' ) ? '' : str_replace( ' ', 'T', substr( $value, 0, 16 ) );
	printf(
		'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="datetime-local" id="%1$s" name="%3$s" value="%4$s" required></td></tr>',
		esc_attr( ProductFields::id( $name ) ),
		esc_html( $label ),
		esc_attr( $name ),
		esc_attr( $value )
	);
};
/**
 * Prints a row with a multiple choice list.
 *
 * @param string            $label   Label.
 * @param string            $name    Field name (posted as name[]).
 * @param array<int,string> $options Id => label.
 * @param int[]             $chosen  Chosen ids.
 * @param string            $help    Help text.
 */
$bs_store_multi = static function ( string $label, string $name, array $options, array $chosen, string $help ): void {
	$id = ProductFields::id( $name );
	printf( '<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><select multiple size="%3$d" class="regular-text" id="%1$s" name="%4$s[]" aria-describedby="%1$s-help">', esc_attr( $id ), esc_html( $label ), (int) min( 8, max( 3, count( $options ) ) ), esc_attr( $name ) );
	foreach ( $options as $value => $text ) {
		printf( '<option value="%1$d"%2$s>%3$s</option>', (int) $value, in_array( (int) $value, $chosen, true ) ? ' selected' : '', esc_html( $text ) );
	}
	printf( '</select><p class="description" id="%1$s-help">%2$s</p></td></tr>', esc_attr( $id ), esc_html( $help ) );
};
/**
 * Prints a group of radio buttons.
 *
 * @param string               $legend  Legend.
 * @param string               $name    Field name.
 * @param array<string,string> $options Value => label.
 * @param string               $value   Chosen value.
 */
$bs_store_radios = static function ( string $legend, string $name, array $options, string $value ): void {
	printf( '<tr><th scope="row">%s</th><td><fieldset><legend class="screen-reader-text">%s</legend>', esc_html( $legend ), esc_html( $legend ) );
	foreach ( $options as $option => $text ) {
		printf( '<label><input type="radio" name="%1$s" value="%2$s"%3$s> %4$s</label><br>', esc_attr( $name ), esc_attr( $option ), checked( $option, $value, false ), esc_html( $text ) );
	}
	echo '</fieldset></td></tr>';
};

$bs_store_target   = (int) $bs_store_values['reduction_product'];
$bs_store_discount = (float) $bs_store_values['reduction_percent'] > 0 ? 'percent' : ( (float) $bs_store_values['reduction_amount'] > 0 ? 'amount' : 'off' );
$bs_store_apply_to = match ( true ) {
	-1 === $bs_store_target => 'cheapest',
	-2 === $bs_store_target => 'selected',
	0 !== $bs_store_target  => 'product',
	default                 => 'order',
};
$bs_store_yes_no = array(
	0 => __( 'Without tax', 'bs-store' ),
	1 => __( 'With tax', 'bs-store' ),
);
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php echo esc_html( $bs_store['id'] > 0 ? __( 'Edit cart rule', 'bs-store' ) : __( 'New cart rule', 'bs-store' ) ); ?></h1>
		<div class="bs-admin-header__actions">
			<a class="button" href="<?php echo esc_url( CartRulesPage::url() ); ?>"><?php esc_html_e( 'Back to list', 'bs-store' ); ?></a>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-bs-store-cart-rule-form>
		<input type="hidden" name="action" value="bs_store_cart_rule_save">
		<input type="hidden" name="id" value="<?php echo esc_attr( (string) $bs_store['id'] ); ?>">
		<input type="hidden" name="tab" value="information" data-bs-store-current-tab>
		<?php wp_nonce_field( CartRulesPage::SLUG ); ?>

		<div class="bs-store-product__layout">
			<nav class="bs-store-product__tabs" aria-label="<?php esc_attr_e( 'Cart rule tabs', 'bs-store' ); ?>">
				<ul role="tablist" aria-orientation="vertical">
					<?php foreach ( $bs_store_tabs as $bs_store_slug => $bs_store_title ) : ?>
						<li role="presentation">
							<a role="tab" id="bs-store-tab-<?php echo esc_attr( $bs_store_slug ); ?>" href="#<?php echo esc_attr( $bs_store_slug ); ?>" aria-controls="<?php echo esc_attr( $bs_store_slug ); ?>" data-bs-store-tab="<?php echo esc_attr( $bs_store_slug ); ?>">
								<?php echo esc_html( $bs_store_title ); ?>
								<?php if ( isset( $bs_store['tab_errors'][ $bs_store_slug ] ) ) : ?>
									<span class="bs-admin-pill"><?php esc_html_e( 'Check', 'bs-store' ); ?></span>
								<?php endif; ?>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			</nav>

			<div class="bs-store-product__panels">
				<?php foreach ( $bs_store_tabs as $bs_store_slug => $bs_store_title ) : ?>
					<?php $bs_store_errors = $bs_store['tab_errors'][ $bs_store_slug ] ?? array(); ?>
					<section class="bs-admin-section" role="tabpanel" id="<?php echo esc_attr( $bs_store_slug ); ?>" aria-labelledby="bs-store-tab-<?php echo esc_attr( $bs_store_slug ); ?>" data-bs-store-panel data-bs-store-invalid="<?php echo esc_attr( (string) wp_json_encode( array_keys( $bs_store_errors ) ) ); ?>">
						<h2><?php echo esc_html( $bs_store_title ); ?></h2>
						<?php if ( array() !== $bs_store_errors ) : ?>
							<div class="bs-admin-notice bs-admin-notice--error" role="alert">
								<ul>
									<?php foreach ( $bs_store_errors as $bs_store_message ) : ?>
										<li><?php echo esc_html( $bs_store_message ); ?></li>
									<?php endforeach; ?>
								</ul>
							</div>
						<?php endif; ?>
						<?php require __DIR__ . '/cart-rule-' . $bs_store_slug . '.php'; ?>
					</section>
				<?php endforeach; ?>

				<div class="bs-store-form-footer">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'bs-store' ); ?></button>
					<a class="button bs-store-form-footer__cancel" href="<?php echo esc_url( CartRulesPage::url() ); ?>"><?php esc_html_e( 'Cancel', 'bs-store' ); ?></a>
				</div>
			</div>
		</div>
	</form>
</div>
