<?php
/**
 * Table rules, initial state and translated strings for the calculator.
 *
 * @package BlazingSun\BlackjackCalculator
 */

declare(strict_types=1);

namespace BlazingSun\BlackjackCalculator\Service;

/**
 * Everything the block template needs that is not markup.
 */
final class CalculatorService {

	public const STORE         = 'bs/blackjack-calculator';
	public const DECK_OPTIONS  = array( 1, 2, 4, 6, 8 );
	public const DEFAULT_DECKS = 6;
	public const RANKS         = array( 'A', '2', '3', '4', '5', '6', '7', '8', '9', '10', 'J', 'Q', 'K' );

	/**
	 * Whitelists the table rules. Accepts block attributes (camelCase,
	 * typed) and shortcode attributes (snake_case, strings).
	 *
	 * @param array<string,mixed> $attributes Raw attributes.
	 * @return array{decks:int,surrender:bool,dealerHitsSoft17:bool}
	 */
	public function normalize_attributes( array $attributes ): array {
		$decks = (int) ( $attributes['decks'] ?? self::DEFAULT_DECKS );
		if ( ! in_array( $decks, self::DECK_OPTIONS, true ) ) {
			$decks = self::DEFAULT_DECKS;
		}
		$soft17 = $attributes['dealerHitsSoft17'] ?? $attributes['dealer_hits_soft_17'] ?? true;

		return array(
			'decks'            => $decks,
			'surrender'        => $this->to_bool( $attributes['surrender'] ?? false, false ),
			'dealerHitsSoft17' => $this->to_bool( $soft17, true ),
		);
	}

	/**
	 * Per-block state the Interactivity API hydrates from (data-wp-context).
	 *
	 * @param array<string,mixed> $attributes Raw attributes.
	 * @return array<string,mixed>
	 */
	public function initial_context( array $attributes ): array {
		$rules = $this->normalize_attributes( $attributes );

		return array(
			'deckCount'        => $rules['decks'],
			'surrenderAllowed' => $rules['surrender'],
			'dealerHitsSoft17' => $rules['dealerHitsSoft17'],
			'dealerCards'      => array(),
			'playerCards'      => array(),
			'activeSlot'       => 'dealer',
			'selectedRank'     => '',
			'isCalculating'    => false,
			'pickerOpen'       => false,
			'result'           => null,
			'outcome'          => '',
			'reason'           => '',
			'runId'            => 0,
			'view'             => $this->initial_view(),
		);
	}

	/**
	 * What an empty table shows. Must equal deriveView() in view-model.js
	 * for an empty table; tests/fixtures/initial-view.json pins both sides.
	 *
	 * @return array<string,mixed>
	 */
	public function initial_view(): array {
		return array(
			'show'            => array(
				'dealer'  => true,
				'player1' => true,
				'player2' => true,
				'hit'     => false,
			),
			'active'          => array(
				'dealer'  => true,
				'player1' => false,
				'player2' => false,
				'hit'     => false,
			),
			'hitDisabled'     => true,
			'dealerText'      => '',
			'playerText'      => '',
			'playerBust'      => false,
			'playerBlackjack' => false,
			'showResult'      => false,
			'playerPct'       => '0.0%',
			'dealerPct'       => '0.0%',
			'pushPct'         => '0.0%',
			'outcomeLabel'    => '',
			'outcomeClass'    => 'bs-bjc-recommendation-action',
			'reasonText'      => '',
		);
	}

	/**
	 * Strings the frontend store needs (wp_interactivity_state).
	 *
	 * @return array<string,mixed>
	 */
	public function script_strings(): array {
		return array(
			'showing'  => __( 'Showing', 'bs-blackjack-calculator' ),
			'value'    => __( 'Value', 'bs-blackjack-calculator' ),
			'soft'     => __( 'soft', 'bs-blackjack-calculator' ),
			'outcomes' => array(
				'stand'     => __( 'STAND', 'bs-blackjack-calculator' ),
				'hit'       => __( 'HIT', 'bs-blackjack-calculator' ),
				'double'    => __( 'DOUBLE DOWN', 'bs-blackjack-calculator' ),
				'split'     => __( 'SPLIT', 'bs-blackjack-calculator' ),
				'surrender' => __( 'SURRENDER', 'bs-blackjack-calculator' ),
				'bust'      => __( 'BUST', 'bs-blackjack-calculator' ),
				'blackjack' => __( 'BLACKJACK', 'bs-blackjack-calculator' ),
			),
			'reasons'  => array(
				'lowHand'         => __( 'Low hand value - safe to hit', 'bs-blackjack-calculator' ),
				'strongHand'      => __( 'Strong hand - stand pat', 'bs-blackjack-calculator' ),
				'dealerBust'      => __( 'Dealer likely to bust', 'bs-blackjack-calculator' ),
				'dealerStrong'    => __( 'Dealer has strong upcard', 'bs-blackjack-calculator' ),
				'doubleExcellent' => __( 'Excellent double down opportunity', 'bs-blackjack-calculator' ),
				'doubleGood'      => __( 'Good double down opportunity', 'bs-blackjack-calculator' ),
				'doubleFavorable' => __( 'Favorable double down', 'bs-blackjack-calculator' ),
				'splitAces'       => __( 'Always split aces', 'bs-blackjack-calculator' ),
				'splitEights'     => __( 'Always split 8s', 'bs-blackjack-calculator' ),
				'splitNines'      => __( 'Split 9s against weak dealer', 'bs-blackjack-calculator' ),
				'splitWeakDealer' => __( 'Split against weak dealer', 'bs-blackjack-calculator' ),
				'surrenderStrong' => __( 'Cut losses against strong dealer', 'bs-blackjack-calculator' ),
				'surrenderTen'    => __( 'Cut losses against dealer 10', 'bs-blackjack-calculator' ),
				'softImprove'     => __( 'Soft hand - safe to improve', 'bs-blackjack-calculator' ),
				'softEighteen'    => __( 'Soft 18 vs strong dealer', 'bs-blackjack-calculator' ),
				'busted'          => __( 'Your hand has busted', 'bs-blackjack-calculator' ),
				'congratulations' => __( 'Congratulations!', 'bs-blackjack-calculator' ),
			),
		);
	}

	/**
	 * Suit keys with their glyph, colour class and translated name.
	 *
	 * @return array<string,array{glyph:string,color:string,label:string}>
	 */
	public function suits(): array {
		return array(
			'spades'   => array(
				'glyph' => '♠',
				'color' => 'black',
				'label' => __( 'Spades', 'bs-blackjack-calculator' ),
			),
			'hearts'   => array(
				'glyph' => '♥',
				'color' => 'red',
				'label' => __( 'Hearts', 'bs-blackjack-calculator' ),
			),
			'diamonds' => array(
				'glyph' => '♦',
				'color' => 'red',
				'label' => __( 'Diamonds', 'bs-blackjack-calculator' ),
			),
			'clubs'    => array(
				'glyph' => '♣',
				'color' => 'black',
				'label' => __( 'Clubs', 'bs-blackjack-calculator' ),
			),
		);
	}

	/**
	 * Reads a boolean that may arrive as a real bool or as "true"/"false"/"1"/"0".
	 *
	 * @param mixed $value        Raw value.
	 * @param bool  $default_bool Used when the value is not a recognisable boolean.
	 */
	private function to_bool( mixed $value, bool $default_bool ): bool {
		return filter_var( $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE ) ?? $default_bool;
	}
}
