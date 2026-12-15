<?php
/**
 * Shop import: data of the old shop that is not copied, and why.
 *
 * Expects $bs_store['not_copied']: table => reason.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

if ( array() === $bs_store['not_copied'] ) {
	return;
}
?>
<div class="bs-admin-section">
	<h2><?php esc_html_e( 'Not copied', 'bs-store' ); ?></h2>
	<details>
		<summary>
			<?php
			/* translators: %d: number of tables. */
			echo esc_html( sprintf( __( '%d kinds of data of the old shop have no place in BS Store', 'bs-store' ), count( $bs_store['not_copied'] ) ) );
			?>
		</summary>
		<table class="wp-list-table widefat striped">
			<tbody>
				<?php foreach ( $bs_store['not_copied'] as $bs_store_table => $bs_store_reason ) : ?>
					<tr><th scope="row"><?php echo esc_html( $bs_store_table ); ?></th><td><?php echo esc_html( $bs_store_reason ); ?></td></tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</details>
</div>
