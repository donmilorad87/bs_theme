<?php
/**
 * List of tests.
 *
 * @var array{notice:string,failed:bool,tests:array<int,array{test:\BlazingSun\AbcxTest\Model\Test,labels:string[],totals:array{assigned:int,unique_landings:int,unique_conversions:int,rate:float,best_rate:float},entry_url:string}>} $bs_abcx Set by AdminController::render_page().
 *
 * @package BlazingSun\AbcxTest
 */

use BlazingSun\AbcxTest\Controller\AdminController;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap bs-admin-page bs-abcx-admin">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'BS A/B/X Tests', 'bs-abcx-test' ); ?></h1>
		<div class="bs-admin-header__actions">
			<a class="button button-primary" href="<?php echo esc_url( AdminController::url( array( 'view' => 'edit' ) ) ); ?>"><?php esc_html_e( 'Add test', 'bs-abcx-test' ); ?></a>
		</div>
	</div>
	<hr class="wp-header-end">

	<?php if ( '' !== $bs_abcx['notice'] ) : ?>
		<p class="bs-admin-notice <?php echo $bs_abcx['failed'] ? 'bs-admin-notice--error' : 'bs-admin-notice--success'; ?>" role="status"><?php echo esc_html( $bs_abcx['notice'] ); ?></p>
	<?php endif; ?>

	<p class="description">
		<?php esc_html_e( 'A test splits visitors evenly between its pages. Link to the test address in your campaign: each visitor is sent to one page and keeps seeing that page. A landing is counted when they arrive there, a conversion when they click the element you chose.', 'bs-abcx-test' ); ?>
	</p>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Tests', 'bs-abcx-test' ); ?></h2>
		<?php if ( array() === $bs_abcx['tests'] ) : ?>
			<p class="bs-abcx-empty">
				<?php esc_html_e( 'No tests yet.', 'bs-abcx-test' ); ?>
				<a href="<?php echo esc_url( AdminController::url( array( 'view' => 'edit' ) ) ); ?>"><?php esc_html_e( 'Add the first one', 'bs-abcx-test' ); ?></a>
			</p>
		<?php else : ?>
			<div class="bs-admin-table-wrap">
				<table class="bs-admin-table bs-abcx-tests">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Test', 'bs-abcx-test' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'bs-abcx-test' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Address to send visitors to', 'bs-abcx-test' ); ?></th>
							<th scope="col" class="bs-admin-num"><?php esc_html_e( 'Visitors', 'bs-abcx-test' ); ?></th>
							<th scope="col" class="bs-admin-num"><?php esc_html_e( 'Conversions', 'bs-abcx-test' ); ?></th>
							<th scope="col" class="bs-admin-num"><?php esc_html_e( 'Rate', 'bs-abcx-test' ); ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'bs-abcx-test' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $bs_abcx['tests'] as $bs_abcx_item ) : ?>
							<?php
							$bs_abcx_test    = $bs_abcx_item['test'];
							$bs_abcx_totals  = $bs_abcx_item['totals'];
							$bs_abcx_running = $bs_abcx_test->is_running();
							$bs_abcx_link    = array( 'id' => $bs_abcx_test->get_id() );
							$bs_abcx_report  = AdminController::url( array( 'view' => 'report' ) + $bs_abcx_link );
							?>
							<tr>
								<th scope="row">
									<a href="<?php echo esc_url( $bs_abcx_report ); ?>"><?php echo esc_html( $bs_abcx_test->get_name() ); ?></a>
									<span class="bs-admin-sub">
										<?php
										/* translators: 1: number of pages, 2: their letters, for example "A, B, C". */
										echo esc_html( sprintf( _n( '%1$s page (%2$s)', '%1$s pages (%2$s)', count( $bs_abcx_item['labels'] ), 'bs-abcx-test' ), number_format_i18n( count( $bs_abcx_item['labels'] ) ), implode( ', ', $bs_abcx_item['labels'] ) ) );
										?>
									</span>
								</th>
								<td><span class="bs-admin-pill<?php echo $bs_abcx_running ? ' bs-admin-pill--success' : ''; ?>"><?php echo $bs_abcx_running ? esc_html__( 'Running', 'bs-abcx-test' ) : esc_html__( 'Stopped', 'bs-abcx-test' ); ?></span></td>
								<td>
									<p class="bs-abcx-address">
										<code><?php echo esc_html( $bs_abcx_item['entry_url'] ); ?></code>
										<?php
										$bs_abcx_copy_text = $bs_abcx_item['entry_url'];
										require __DIR__ . '/copy-button.php';
										?>
									</p>
								</td>
								<td class="bs-admin-num"><strong><?php echo esc_html( number_format_i18n( $bs_abcx_totals['unique_landings'] ) ); ?></strong></td>
								<td class="bs-admin-num"><strong><?php echo esc_html( number_format_i18n( $bs_abcx_totals['unique_conversions'] ) ); ?></strong></td>
								<td class="bs-admin-num"><strong><?php echo esc_html( number_format_i18n( $bs_abcx_totals['rate'], 1 ) ); ?>%</strong></td>
								<td>
									<div class="bs-abcx-actions">
										<a class="button button-small button-primary" href="<?php echo esc_url( $bs_abcx_report ); ?>"><?php esc_html_e( 'Report', 'bs-abcx-test' ); ?></a>
										<a class="button button-small" href="<?php echo esc_url( AdminController::url( array( 'view' => 'edit' ) + $bs_abcx_link ) ); ?>"><?php esc_html_e( 'Edit', 'bs-abcx-test' ); ?></a>
										<form method="post" action="<?php echo esc_url( AdminController::url() ); ?>">
											<?php wp_nonce_field( AdminController::NONCE_ACTION ); ?>
											<input type="hidden" name="test_id" value="<?php echo esc_attr( (string) $bs_abcx_test->get_id() ); ?>">
											<button type="submit" class="button button-small" name="bs_abcx_action" value="<?php echo $bs_abcx_running ? 'stop' : 'start'; ?>">
												<?php echo $bs_abcx_running ? esc_html__( 'Stop', 'bs-abcx-test' ) : esc_html__( 'Start', 'bs-abcx-test' ); ?>
											</button>
										</form>
										<form method="post" action="<?php echo esc_url( AdminController::url() ); ?>" data-bs-abcx-confirm="<?php esc_attr_e( 'Delete this test and all its numbers? This cannot be undone.', 'bs-abcx-test' ); ?>">
											<?php wp_nonce_field( AdminController::NONCE_ACTION ); ?>
											<input type="hidden" name="test_id" value="<?php echo esc_attr( (string) $bs_abcx_test->get_id() ); ?>">
											<button type="submit" class="button button-small button-link-delete" name="bs_abcx_action" value="delete"><?php esc_html_e( 'Delete', 'bs-abcx-test' ); ?></button>
										</form>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</div>
</div>
