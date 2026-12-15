<?php
/**
 * Rank and suit buttons. Shown twice: in the desktop sidebar and in the mobile bottom sheet.
 *
 * Expects $bs_bjc_service (CalculatorService).
 *
 * @package BlazingSun\BlackjackCalculator
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bs-bjc-picker-section">
	<div class="bs-bjc-picker-label"><?php esc_html_e( '1. Choose Rank', 'bs-blackjack-calculator' ); ?></div>
	<div class="bs-bjc-rank-grid">
		<?php foreach ( $bs_bjc_service::RANKS as $bs_bjc_rank ) : ?>
			<button type="button" class="bs-bjc-rank-btn"
				data-wp-context="<?php echo esc_attr( wp_json_encode( array( 'rank' => $bs_bjc_rank ) ) ); ?>"
				data-wp-on--click="actions.selectRank"
				data-wp-class--bs-bjc-selected="state.isRankSelected"
				data-wp-bind--aria-pressed="state.isRankSelected"><?php echo esc_html( $bs_bjc_rank ); ?></button>
		<?php endforeach; ?>
	</div>
</div>

<div class="bs-bjc-picker-section">
	<div class="bs-bjc-picker-label"><?php esc_html_e( '2. Choose Suit', 'bs-blackjack-calculator' ); ?></div>
	<div class="bs-bjc-suit-grid">
		<?php foreach ( $bs_bjc_service->suits() as $bs_bjc_suit_key => $bs_bjc_suit ) : ?>
			<button type="button" class="bs-bjc-suit-btn bs-bjc-<?php echo esc_attr( $bs_bjc_suit['color'] ); ?>" disabled
				aria-label="<?php echo esc_attr( $bs_bjc_suit['label'] ); ?>"
				data-wp-context="<?php echo esc_attr( wp_json_encode( array( 'suit' => $bs_bjc_suit_key ) ) ); ?>"
				data-wp-on--click="actions.selectSuit"
				data-wp-bind--disabled="!context.selectedRank"><?php echo esc_html( $bs_bjc_suit['glyph'] ); ?></button>
		<?php endforeach; ?>
	</div>
</div>
