<?php
/**
 * Win-probability bars. Shown in the sidebar, under the advice on mobile and in the mobile bottom sheet.
 *
 * Expects $bs_bjc_odds_class (extra CSS classes) and $bs_bjc_odds_rows
 * (label => [bar modifier, context key of the percentage]).
 *
 * @package BlazingSun\BlackjackCalculator
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bs-bjc-odds-section <?php echo esc_attr( $bs_bjc_odds_class ); ?>" hidden data-wp-bind--hidden="!context.view.showResult">
	<div class="bs-bjc-odds-title"><?php esc_html_e( 'Win Probability', 'bs-blackjack-calculator' ); ?></div>
	<?php foreach ( $bs_bjc_odds_rows as $bs_bjc_odds_label => $bs_bjc_odds_row ) : ?>
		<div class="bs-bjc-odds-row">
			<span class="bs-bjc-odds-label"><?php echo esc_html( $bs_bjc_odds_label ); ?></span>
			<div class="bs-bjc-odds-bar-container">
				<div class="bs-bjc-odds-bar">
					<div class="bs-bjc-odds-fill bs-bjc-<?php echo esc_attr( $bs_bjc_odds_row[0] ); ?>" data-wp-style--width="context.view.<?php echo esc_attr( $bs_bjc_odds_row[1] ); ?>"></div>
				</div>
			</div>
			<span class="bs-bjc-odds-value" data-wp-text="context.view.<?php echo esc_attr( $bs_bjc_odds_row[1] ); ?>">0.0%</span>
		</div>
	<?php endforeach; ?>
</div>
