<?php
/**
 * One row of dealt cards, rendered on the client from the block context.
 *
 * Expects $bs_bjc_cards_path: the context path of the card list.
 *
 * @package BlazingSun\BlackjackCalculator
 */

defined( 'ABSPATH' ) || exit;
?>
<template data-wp-each--card="<?php echo esc_attr( $bs_bjc_cards_path ); ?>" data-wp-each-key="context.card.key">
	<div class="bs-bjc-card bs-bjc-dealing" data-wp-class--bs-bjc-red="context.card.red" data-wp-class--bs-bjc-black="!context.card.red">
		<div class="bs-bjc-card-inner">
			<div class="bs-bjc-card-front">
				<div class="bs-bjc-card-corner-top">
					<span class="bs-bjc-card-rank" data-wp-text="context.card.rank"></span>
					<span class="bs-bjc-card-suit-small" data-wp-text="context.card.suit"></span>
				</div>
				<span class="bs-bjc-card-center-suit" data-wp-text="context.card.suit"></span>
				<div class="bs-bjc-card-corner-bottom">
					<span class="bs-bjc-card-rank" data-wp-text="context.card.rank"></span>
					<span class="bs-bjc-card-suit-small" data-wp-text="context.card.suit"></span>
				</div>
			</div>
		</div>
		<button type="button" class="bs-bjc-card-remove" aria-label="<?php esc_attr_e( 'Remove card', 'bs-blackjack-calculator' ); ?>" data-wp-on--click="actions.removeCard">&times;</button>
	</div>
</template>
