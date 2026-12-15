<?php
/**
 * Page links below a stock list.
 *
 * Expects $bs_store: pages, paged.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

if ( $bs_store['pages'] <= 1 ) {
	return;
}
?>
<div class="tablenav bottom">
	<div class="tablenav-pages">
		<?php
		echo wp_kses_post(
			(string) paginate_links(
				array(
					'base'    => add_query_arg( 'paged', '%#%' ),
					'format'  => '',
					'current' => $bs_store['paged'],
					'total'   => $bs_store['pages'],
				)
			)
		);
		?>
	</div>
</div>
