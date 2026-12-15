<?php
/**
 * BS Blackjack Calculator — server render.
 *
 * Receives $attributes, $content, $block from WordPress. All behaviour is
 * in view.js (Interactivity API); this file only prints the empty table.
 *
 * @package BlazingSun\BlackjackCalculator
 */

use BlazingSun\BlackjackCalculator\Service\CalculatorService;

defined( 'ABSPATH' ) || exit;

$bs_bjc_service   = new CalculatorService();
$bs_bjc_context   = $bs_bjc_service->initial_context( is_array( $attributes ?? null ) ? $attributes : array() );
$bs_bjc_dialog_id = wp_unique_id( 'bs-bjc-dialog-title-' );
$bs_bjc_odds_main = array(
	__( 'You', 'bs-blackjack-calculator' )    => array( 'player', 'playerPct' ),
	__( 'Dealer', 'bs-blackjack-calculator' ) => array( 'dealer', 'dealerPct' ),
);
$bs_bjc_odds_full = $bs_bjc_odds_main + array( __( 'Push', 'bs-blackjack-calculator' ) => array( 'push', 'pushPct' ) );

wp_interactivity_state( CalculatorService::STORE, array( 'i18n' => $bs_bjc_service->script_strings() ) );
?>
<div <?php echo wp_kses_data( get_block_wrapper_attributes( array( 'class' => 'bs-bjc-calculator' ) ) ); ?>
	data-wp-interactive="<?php echo esc_attr( CalculatorService::STORE ); ?>"
	data-wp-context="<?php echo esc_attr( wp_json_encode( $bs_bjc_context ) ); ?>"
	data-wp-on-document--keydown="actions.closePickerOnEscape">

	<header class="bs-bjc-header">
		<h2 class="bs-bjc-logo"><?php esc_html_e( 'Blackjack Odds', 'bs-blackjack-calculator' ); ?></h2>
		<p class="bs-bjc-tagline"><?php esc_html_e( 'Professional Strategy Calculator', 'bs-blackjack-calculator' ); ?></p>
	</header>

	<div class="bs-bjc-settings-bar" role="group" aria-label="<?php esc_attr_e( 'Game settings', 'bs-blackjack-calculator' ); ?>">
		<div class="bs-bjc-setting-group">
			<span class="bs-bjc-setting-label"><?php esc_html_e( 'Decks', 'bs-blackjack-calculator' ); ?></span>
			<div class="bs-bjc-select-wrapper">
				<select class="bs-bjc-select" aria-label="<?php esc_attr_e( 'Number of decks', 'bs-blackjack-calculator' ); ?>" data-wp-on--change="actions.setDecks">
					<?php foreach ( CalculatorService::DECK_OPTIONS as $bs_bjc_decks ) : ?>
						<option value="<?php echo esc_attr( (string) $bs_bjc_decks ); ?>" <?php selected( $bs_bjc_decks, $bs_bjc_context['deckCount'] ); ?>>
							<?php
							/* translators: %d: number of decks. */
							echo esc_html( sprintf( _n( '%d Deck', '%d Decks', $bs_bjc_decks, 'bs-blackjack-calculator' ), $bs_bjc_decks ) );
							?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>
		</div>

		<div class="bs-bjc-setting-group">
			<span class="bs-bjc-setting-label"><?php esc_html_e( 'Surrender', 'bs-blackjack-calculator' ); ?></span>
			<label class="bs-bjc-toggle">
				<input type="checkbox" aria-label="<?php esc_attr_e( 'Allow surrender', 'bs-blackjack-calculator' ); ?>" <?php checked( $bs_bjc_context['surrenderAllowed'] ); ?> data-wp-on--change="actions.toggleSurrender">
				<span class="bs-bjc-toggle-slider"></span>
			</label>
		</div>

		<div class="bs-bjc-setting-group">
			<span class="bs-bjc-setting-label"><?php esc_html_e( 'Dealer Hits Soft 17', 'bs-blackjack-calculator' ); ?></span>
			<label class="bs-bjc-toggle">
				<input type="checkbox" aria-label="<?php esc_attr_e( 'Dealer hits on soft 17', 'bs-blackjack-calculator' ); ?>" <?php checked( $bs_bjc_context['dealerHitsSoft17'] ); ?> data-wp-on--change="actions.toggleSoft17">
				<span class="bs-bjc-toggle-slider"></span>
			</label>
		</div>
	</div>

	<div class="bs-bjc-main-layout">
		<div class="bs-bjc-table-area">
			<section class="bs-bjc-cards-section" aria-label="<?php esc_attr_e( "Dealer's cards", 'bs-blackjack-calculator' ); ?>">
				<h3 class="bs-bjc-section-title"><?php esc_html_e( "Dealer's Hand", 'bs-blackjack-calculator' ); ?></h3>
				<div class="bs-bjc-cards-row">
					<?php
					$bs_bjc_cards_path = 'context.dealerCards';
					require __DIR__ . '/parts/cards.php';
					$bs_bjc_slot_id = 'dealer';
					require __DIR__ . '/parts/slot.php';
					?>
					<div class="bs-bjc-card" aria-hidden="true"><div class="bs-bjc-card-inner"><div class="bs-bjc-card-back"></div></div></div>
				</div>
				<div class="bs-bjc-hand-value" aria-live="polite" data-wp-text="context.view.dealerText"></div>
			</section>

			<section class="bs-bjc-cards-section" aria-label="<?php esc_attr_e( "Player's cards", 'bs-blackjack-calculator' ); ?>">
				<h3 class="bs-bjc-section-title"><?php esc_html_e( 'Your Hand', 'bs-blackjack-calculator' ); ?></h3>
				<div class="bs-bjc-cards-row">
					<?php
					$bs_bjc_cards_path = 'context.playerCards';
					require __DIR__ . '/parts/cards.php';
					foreach ( array( 'player1', 'player2', 'hit' ) as $bs_bjc_slot_id ) {
						require __DIR__ . '/parts/slot.php';
					}
					?>
				</div>
				<div class="bs-bjc-hand-value" aria-live="polite" data-wp-text="context.view.playerText"
					data-wp-class--bs-bjc-bust="context.view.playerBust" data-wp-class--bs-bjc-blackjack="context.view.playerBlackjack"></div>
			</section>

			<div class="bs-bjc-recommendation-section" hidden data-wp-bind--hidden="!context.view.showResult">
				<div class="bs-bjc-recommendation-box" aria-live="polite">
					<div class="bs-bjc-recommendation-label"><?php esc_html_e( 'Optimal Play', 'bs-blackjack-calculator' ); ?></div>
					<div class="bs-bjc-recommendation-action" data-wp-bind--class="context.view.outcomeClass" data-wp-text="context.view.outcomeLabel"></div>
					<div class="bs-bjc-recommendation-detail" data-wp-text="context.view.reasonText"></div>
				</div>
			</div>

			<?php
			$bs_bjc_odds_class = 'bs-bjc-mobile-odds bs-bjc-inline-odds';
			$bs_bjc_odds_rows  = $bs_bjc_odds_main;
			require __DIR__ . '/parts/odds.php';
			?>

			<div class="bs-bjc-calculating-indicator" role="status" hidden data-wp-bind--hidden="!context.isCalculating">
				<span class="bs-bjc-spinner" aria-hidden="true"></span>
				<span><?php esc_html_e( 'Calculating odds...', 'bs-blackjack-calculator' ); ?></span>
			</div>

			<div class="bs-bjc-action-buttons">
				<button type="button" class="bs-bjc-btn bs-bjc-btn-primary bs-bjc-hit-btn" disabled
					aria-label="<?php esc_attr_e( 'Hit - draw another card', 'bs-blackjack-calculator' ); ?>"
					data-wp-on--click="actions.hit" data-wp-bind--disabled="context.view.hitDisabled">
					<?php esc_html_e( 'Hit', 'bs-blackjack-calculator' ); ?>
				</button>
				<button type="button" class="bs-bjc-btn bs-bjc-btn-secondary"
					aria-label="<?php esc_attr_e( 'Start new hand', 'bs-blackjack-calculator' ); ?>" data-wp-on--click="actions.newHand">
					<?php esc_html_e( 'New Hand', 'bs-blackjack-calculator' ); ?>
				</button>
			</div>
		</div>

		<aside class="bs-bjc-card-picker" aria-label="<?php esc_attr_e( 'Card selector', 'bs-blackjack-calculator' ); ?>">
			<h3 class="bs-bjc-picker-title"><?php esc_html_e( 'Select Card', 'bs-blackjack-calculator' ); ?></h3>
			<?php
			require __DIR__ . '/parts/picker.php';
			$bs_bjc_odds_class = '';
			$bs_bjc_odds_rows  = $bs_bjc_odds_full;
			require __DIR__ . '/parts/odds.php';
			?>
		</aside>
	</div>

	<div class="bs-bjc-mobile-picker-overlay" data-wp-class--bs-bjc-active="context.pickerOpen" data-wp-on--click="actions.closePickerOnBackdrop">
		<div class="bs-bjc-mobile-picker">
			<div class="bs-bjc-mobile-picker-header">
				<h3 class="bs-bjc-picker-title"><?php esc_html_e( 'Select Card', 'bs-blackjack-calculator' ); ?></h3>
				<button type="button" class="bs-bjc-mobile-picker-close" aria-label="<?php esc_attr_e( 'Close picker', 'bs-blackjack-calculator' ); ?>" data-wp-on--click="actions.closePicker">&times;</button>
			</div>
			<?php
			require __DIR__ . '/parts/picker.php';
			$bs_bjc_odds_class = 'bs-bjc-mobile-odds';
			$bs_bjc_odds_rows  = $bs_bjc_odds_main;
			require __DIR__ . '/parts/odds.php';
			?>
		</div>
	</div>

	<footer class="bs-bjc-footer">
		<p><?php esc_html_e( 'For educational purposes only. Gambling involves risk.', 'bs-blackjack-calculator' ); ?></p>
	</footer>

	<dialog class="bs-bjc-dialog" aria-labelledby="<?php echo esc_attr( $bs_bjc_dialog_id ); ?>" data-wp-on--click="actions.closeDialogOnBackdrop">
		<button type="button" class="bs-bjc-dialog-close" aria-label="<?php esc_attr_e( 'Close', 'bs-blackjack-calculator' ); ?>" data-wp-on--click="actions.closeDialog">&#10005;</button>
		<h3 class="bs-bjc-dialog-title" id="<?php echo esc_attr( $bs_bjc_dialog_id ); ?>"><?php esc_html_e( 'Card Already Dealt', 'bs-blackjack-calculator' ); ?></h3>
		<p class="bs-bjc-dialog-message"><?php esc_html_e( 'This card has already been used. Please choose a different card.', 'bs-blackjack-calculator' ); ?></p>
	</dialog>
</div>
