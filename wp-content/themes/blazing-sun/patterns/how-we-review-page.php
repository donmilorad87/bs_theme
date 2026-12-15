<?php
/**
 * Title: How we review page
 * Slug: blazing-sun/how-we-review-page
 * Categories: blazing-sun
 * Keywords: review, process, steps, score
 * Description: A complete "how we review" page with demo text: hero, what we look at, the review steps, score table, tip and FAQ.
 * Post Types: page
 * Viewport Width: 1400
 *
 * @package BlazingSun
 */

// Block comments built from arrays: serialize_block_attributes() writes the exact JSON the editor saves.
$bs_blocks = array(
	array(
		'hero',
		array(
			'eyebrow' => 'Our method',
			'title'   => 'How we review',
			'text'    => 'Every review follows the same process, so scores can be compared.',
		),
	),
	array(
		'content-boxes',
		array(
			'title'       => 'What we look at',
			'text'        => 'The same criteria in every review.',
			'showAnchors' => true,
			'items'       => array(
				array(
					'title'   => 'Value and terms',
					'content' => 'The headline offer, the conditions attached and how long you have to use it.',
				),
				array(
					'title'   => 'Payments',
					'content' => 'The methods available, the fees and how long each one takes.',
				),
				array(
					'title'   => 'Support',
					'content' => 'How fast and how well real questions are answered.',
				),
				array(
					'title'   => 'Safety',
					'content' => 'Licences, data protection and how complaints are handled.',
				),
			),
		),
	),
	array(
		'steps',
		array(
			'title' => 'Our review process',
			'text'  => 'The steps every review goes through before it is published.',
			'items' => array(
				array(
					'title' => 'Create an account',
					'text'  => 'We sign up as a normal customer and complete any verification.',
				),
				array(
					'title' => 'Try the offer',
					'text'  => 'We take the advertised offer and record the conditions.',
				),
				array(
					'title' => 'Test payments',
					'text'  => 'We pay and withdraw with the main methods and time each one.',
				),
				array(
					'title' => 'Score and publish',
					'text'  => 'Every area is scored on the same checklist, then an editor signs off.',
				),
			),
		),
	),
	array(
		'table',
		array(
			'caption' => 'How the score is calculated',
			'rows'    => 'Category | Weight
Value and terms | 30%
Payments | 25%
Product | 20%
Support | 15%
Safety | 10%',
		),
	),
	array(
		'callout',
		array(
			'variant' => 'tip',
			'text'    => 'A provider without a valid licence is never listed, whatever its score.',
		),
	),
	'<!-- wp:heading {"anchor":"keeping-reviews-up-to-date"} --><h2 class="wp-block-heading" id="keeping-reviews-up-to-date">Keeping reviews up to date</h2><!-- /wp:heading -->',
	'<!-- wp:paragraph --><p>We revisit providers when offers, payments or licences change, and every review shows the date it was last checked.</p><!-- /wp:paragraph -->',
	array(
		'faq',
		array(
			'title' => 'Frequently asked questions',
			'items' => array(
				array(
					'question' => 'Can a company pay for a better score?',
					'answer'   => 'No. Commercial relationships never change the checklist or the published score.',
				),
				array(
					'question' => 'How often are reviews updated?',
					'answer'   => 'Whenever offers, payments or licensing change, and every page is date-stamped.',
				),
				array(
					'question' => 'Do you test with real money?',
					'answer'   => 'Yes. Every review includes a real payment and withdrawal.',
				),
			),
		),
	),
);
foreach ( $bs_blocks as $bs_block ) {
	if ( is_string( $bs_block ) ) {
		echo wp_kses_post( $bs_block ) . "\n";
		continue;
	}
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- serialize_block_attributes() escapes for the block comment.
	echo '<!-- wp:blazing-sun/' . esc_attr( $bs_block[0] ) . ' ' . serialize_block_attributes( $bs_block[1] ) . " /-->\n";
}
