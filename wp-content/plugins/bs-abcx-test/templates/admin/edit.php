<?php
/**
 * Add / edit a test.
 *
 * @var array{test_id:int,name:string,slug:string,variants:array<int,array{post_id:int,selector:string}>,error:string,entry_base:string,max_variants:int} $bs_abcx Set by AdminController::render_page().
 *
 * @package BlazingSun\AbcxTest
 */

use BlazingSun\AbcxTest\Controller\AdminController;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap bs-admin-page bs-abcx-admin">
	<div class="bs-admin-header">
		<h1><?php echo 0 === $bs_abcx['test_id'] ? esc_html__( 'Add test', 'bs-abcx-test' ) : esc_html__( 'Edit test', 'bs-abcx-test' ); ?></h1>
		<div class="bs-admin-header__actions">
			<a class="button" href="<?php echo esc_url( AdminController::url() ); ?>"><?php esc_html_e( 'All tests', 'bs-abcx-test' ); ?></a>
		</div>
	</div>
	<hr class="wp-header-end">

	<?php if ( '' !== $bs_abcx['error'] ) : ?>
		<p class="bs-admin-notice bs-admin-notice--error" role="alert"><?php echo esc_html( $bs_abcx['error'] ); ?></p>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( AdminController::url() ); ?>">
		<?php wp_nonce_field( AdminController::NONCE_ACTION ); ?>
		<input type="hidden" name="bs_abcx_action" value="save">
		<input type="hidden" name="test_id" value="<?php echo esc_attr( (string) $bs_abcx['test_id'] ); ?>">

		<div class="bs-admin-section">
			<h2><?php esc_html_e( 'Details', 'bs-abcx-test' ); ?></h2>
			<div>
				<p class="bs-abcx-field">
					<label for="bs-abcx-name"><?php esc_html_e( 'Name', 'bs-abcx-test' ); ?></label>
					<input type="text" id="bs-abcx-name" name="test[name]" value="<?php echo esc_attr( $bs_abcx['name'] ); ?>" maxlength="190" required>
				</p>
				<div class="bs-abcx-field">
					<label for="bs-abcx-slug"><?php esc_html_e( 'Address', 'bs-abcx-test' ); ?></label>
					<div class="bs-abcx-field__address">
						<code><?php echo esc_html( $bs_abcx['entry_base'] ); ?></code>
						<input type="text" id="bs-abcx-slug" name="test[slug]" value="<?php echo esc_attr( $bs_abcx['slug'] ); ?>" maxlength="100" aria-describedby="bs-abcx-slug-help">
					</div>
					<p class="description" id="bs-abcx-slug-help"><?php esc_html_e( 'Visitors who open this address are split between the pages below. Leave empty to make it from the name.', 'bs-abcx-test' ); ?></p>
				</div>
			</div>
		</div>

		<div class="bs-admin-section">
			<h2><?php esc_html_e( 'Pages', 'bs-abcx-test' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Visitors are shared equally: two pages get half each, ten pages a tenth each.', 'bs-abcx-test' ); ?></p>
			<div class="bs-admin-table-wrap">
				<table class="bs-admin-table bs-abcx-variants" data-max="<?php echo esc_attr( (string) $bs_abcx['max_variants'] ); ?>">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Variant', 'bs-abcx-test' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Page', 'bs-abcx-test' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Conversion element (#id or .class)', 'bs-abcx-test' ); ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Remove', 'bs-abcx-test' ); ?></span></th>
						</tr>
					</thead>
					<tbody class="bs-abcx-variants__rows">
						<?php
						foreach ( $bs_abcx['variants'] as $bs_abcx_position => $bs_abcx_row ) {
							$bs_abcx_index = (string) $bs_abcx_position;
							require __DIR__ . '/variant-row.php';
						}
						?>
					</tbody>
				</table>
			</div>
			<template class="bs-abcx-variants__template">
				<?php
				$bs_abcx_index = '__i__';
				$bs_abcx_row   = array(
					'post_id'  => 0,
					'selector' => '',
				);
				require __DIR__ . '/variant-row.php';
				?>
			</template>
			<div class="bs-abcx-variants__foot">
				<button type="button" class="button bs-abcx-variants__add"><?php esc_html_e( 'Add page', 'bs-abcx-test' ); ?></button>
				<span class="description"><?php esc_html_e( 'A click on the conversion element counts as a conversion. Removing a page deletes its numbers.', 'bs-abcx-test' ); ?></span>
			</div>
		</div>

		<p class="bs-abcx-submit">
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Save test', 'bs-abcx-test' ); ?></button>
			<a class="button" href="<?php echo esc_url( AdminController::url() ); ?>"><?php esc_html_e( 'Cancel', 'bs-abcx-test' ); ?></a>
		</p>
	</form>
</div>
