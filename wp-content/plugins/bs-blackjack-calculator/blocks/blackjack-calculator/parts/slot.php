<?php
/**
 * An empty card slot the visitor clicks to choose a card for it.
 *
 * Expects $bs_bjc_slot_id: dealer | player1 | player2 | hit.
 *
 * @package BlazingSun\BlackjackCalculator
 */

defined( 'ABSPATH' ) || exit;
?>
<button type="button" class="bs-bjc-card-slot<?php echo 'dealer' === $bs_bjc_slot_id ? ' bs-bjc-active' : ''; ?>"
	aria-label="<?php esc_attr_e( 'Click to select a card', 'bs-blackjack-calculator' ); ?>"
	data-wp-context="<?php echo esc_attr( wp_json_encode( array( 'slotId' => $bs_bjc_slot_id ) ) ); ?>"
	data-wp-on--click="actions.selectSlot"
	data-wp-bind--hidden="!context.view.show.<?php echo esc_attr( $bs_bjc_slot_id ); ?>"
	data-wp-class--bs-bjc-active="context.view.active.<?php echo esc_attr( $bs_bjc_slot_id ); ?>">
	<span class="bs-bjc-card-slot-icon" aria-hidden="true">+</span>
</button>
