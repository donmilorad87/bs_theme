<?php
/**
 * Report of one test: the address, whole-test numbers, then one table row per page.
 *
 * @var array{test:\BlazingSun\AbcxTest\Model\Test,rows:array<int,array<string,int|float|string>>,totals:array{assigned:int,unique_landings:int,unique_conversions:int,rate:float,best_rate:float},entry_url:string} $bs_abcx Set by AdminController::render_page().
 *
 * @package BlazingSun\AbcxTest
 */

use BlazingSun\AbcxTest\Controller\AdminController;

defined( 'ABSPATH' ) || exit;

$bs_abcx_test    = $bs_abcx['test'];
$bs_abcx_totals  = $bs_abcx['totals'];
$bs_abcx_running = $bs_abcx_test->is_running();
$bs_abcx_kpis    = array(
	__( 'Visitors sent', 'bs-abcx-test' )      => number_format_i18n( $bs_abcx_totals['assigned'] ),
	__( 'Unique landings', 'bs-abcx-test' )    => number_format_i18n( $bs_abcx_totals['unique_landings'] ),
	__( 'Unique conversions', 'bs-abcx-test' ) => number_format_i18n( $bs_abcx_totals['unique_conversions'] ),
	__( 'Conversion rate', 'bs-abcx-test' )    => number_format_i18n( $bs_abcx_totals['rate'], 1 ) . '%',
);
?>
<div class="wrap bs-admin-page bs-abcx-admin">
	<div class="bs-admin-header">
		<h1><?php echo esc_html( $bs_abcx_test->get_name() ); ?></h1>
		<div class="bs-admin-header__actions">
			<a class="button" href="<?php echo esc_url( AdminController::url() ); ?>"><?php esc_html_e( 'All tests', 'bs-abcx-test' ); ?></a>
			<a class="button button-primary" href="
			<?php
			echo esc_url(
				AdminController::url(
					array(
						'view' => 'edit',
						'id'   => $bs_abcx_test->get_id(),
					)
				)
			);
			?>
			"><?php esc_html_e( 'Edit', 'bs-abcx-test' ); ?></a>
		</div>
	</div>
	<hr class="wp-header-end">

	<div class="bs-admin-section">
			<p class="bs-abcx-address">
				<span class="bs-admin-pill<?php echo $bs_abcx_running ? ' bs-admin-pill--success' : ''; ?>"><?php echo $bs_abcx_running ? esc_html__( 'Running', 'bs-abcx-test' ) : esc_html__( 'Stopped', 'bs-abcx-test' ); ?></span>
				<span class="bs-abcx-address__label"><?php esc_html_e( 'Send visitors to', 'bs-abcx-test' ); ?></span>
				<code><?php echo esc_html( $bs_abcx['entry_url'] ); ?></code>
				<?php
				$bs_abcx_copy_text = $bs_abcx['entry_url'];
				require __DIR__ . '/copy-button.php';
				?>
			</p>
	</div>

	<dl class="bs-abcx-kpis">
		<?php foreach ( $bs_abcx_kpis as $bs_abcx_term => $bs_abcx_value ) : ?>
			<div class="bs-abcx-kpi<?php echo array_key_last( $bs_abcx_kpis ) === $bs_abcx_term ? ' bs-abcx-kpi--accent' : ''; ?>">
				<dt><?php echo esc_html( $bs_abcx_term ); ?></dt>
				<dd><?php echo esc_html( $bs_abcx_value ); ?></dd>
			</div>
		<?php endforeach; ?>
	</dl>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Pages', 'bs-abcx-test' ); ?></h2>
		<div class="bs-admin-table-wrap">
			<table class="bs-admin-table bs-abcx-report-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Page', 'bs-abcx-test' ); ?></th>
						<th scope="col" class="bs-admin-num"><?php esc_html_e( 'Visitors sent', 'bs-abcx-test' ); ?></th>
						<th scope="col" class="bs-admin-num"><?php esc_html_e( 'Landings', 'bs-abcx-test' ); ?></th>
						<th scope="col" class="bs-admin-num"><?php esc_html_e( 'Conversions', 'bs-abcx-test' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Conversion rate', 'bs-abcx-test' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $bs_abcx['rows'] as $bs_abcx_row ) : ?>
						<?php
						$bs_abcx_best  = (float) $bs_abcx_row['rate'] > 0 && (float) $bs_abcx_row['rate'] === $bs_abcx_totals['best_rate'];
						$bs_abcx_share = $bs_abcx_totals['assigned'] > 0 ? round( 100 * (int) $bs_abcx_row['assigned'] / $bs_abcx_totals['assigned'], 1 ) : 0.0;
						?>
						<tr data-variant="<?php echo esc_attr( (string) $bs_abcx_row['label'] ); ?>"<?php echo $bs_abcx_best ? ' class="bs-abcx-best"' : ''; ?>>
							<th scope="row">
								<span class="bs-abcx-chip"><?php echo esc_html( (string) $bs_abcx_row['label'] ); ?></span>
								<a href="<?php echo esc_url( (string) get_permalink( (int) $bs_abcx_row['post_id'] ) ); ?>"><?php echo esc_html( get_the_title( (int) $bs_abcx_row['post_id'] ) ); ?></a>
								<?php if ( $bs_abcx_best ) : ?>
									<span class="bs-admin-pill bs-admin-pill--success"><?php esc_html_e( 'Best', 'bs-abcx-test' ); ?></span>
								<?php endif; ?>
								<span class="bs-admin-sub"><?php esc_html_e( 'Conversion: click on', 'bs-abcx-test' ); ?> <code><?php echo esc_html( (string) $bs_abcx_row['selector'] ); ?></code></span>
							</th>
							<td class="bs-admin-num">
								<strong data-column="assigned"><?php echo esc_html( number_format_i18n( (int) $bs_abcx_row['assigned'] ) ); ?></strong>
								<span class="bs-admin-sub">
									<?php
									/* translators: %s: percentage of all visitors, for example "33.3". */
									echo esc_html( sprintf( __( '%s%% of all', 'bs-abcx-test' ), number_format_i18n( $bs_abcx_share, 1 ) ) );
									?>
								</span>
							</td>
							<?php foreach ( array( array( 'landings', 'unique_landings' ), array( 'conversions', 'unique_conversions' ) ) as list( $bs_abcx_total_key, $bs_abcx_unique_key ) ) : ?>
								<td class="bs-admin-num">
									<strong data-column="<?php echo esc_attr( $bs_abcx_total_key ); ?>"><?php echo esc_html( number_format_i18n( (int) $bs_abcx_row[ $bs_abcx_total_key ] ) ); ?></strong>
									<span class="bs-admin-sub">
										<span data-column="<?php echo esc_attr( $bs_abcx_unique_key ); ?>"><?php echo esc_html( number_format_i18n( (int) $bs_abcx_row[ $bs_abcx_unique_key ] ) ); ?></span>
										<?php esc_html_e( 'unique', 'bs-abcx-test' ); ?>
									</span>
								</td>
							<?php endforeach; ?>
							<td class="bs-abcx-rate">
								<strong data-column="rate"><?php echo esc_html( number_format_i18n( (float) $bs_abcx_row['rate'], 1 ) ); ?>%</strong>
								<progress class="bs-abcx-bar" max="<?php echo esc_attr( (string) max( 1, $bs_abcx_totals['best_rate'] ) ); ?>" value="<?php echo esc_attr( (string) $bs_abcx_row['rate'] ); ?>" aria-label="<?php esc_attr_e( 'Conversion rate compared with the best page', 'bs-abcx-test' ); ?>"></progress>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>

	<p class="description">
		<?php esc_html_e( 'Landings and conversions count every time; "unique" counts each visitor once. Conversion rate is unique conversions divided by unique landings. Only visitors who came through the test address are counted.', 'bs-abcx-test' ); ?>
	</p>
</div>
