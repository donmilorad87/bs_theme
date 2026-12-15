<?php
/**
 * Title: Rewards profile
 * Slug: blazing-sun/rewards-profile
 * Categories: blazing-sun
 * Keywords: rewards, profile, loyalty, challenges, packages
 * Description: The member rewards page with demo text: pending and completed challenges, the grand prize, reward packages and FAQ.
 * Post Types: page
 * Viewport Width: 1400
 *
 * @package BlazingSun
 */

// Block comments built from arrays: serialize_block_attributes() writes the exact JSON the editor saves.
$bs_blocks = array(
	array(
		'loyalty-challenges',
		array(
			'title' => 'Pending challenges',
			'text'  => 'Finish these to earn points and move up a level.',
			'items' => array(
				array(
					'title' => 'Write a review',
					'text'  => 'Rate something you tried',
					'badge' => '+6 points',
				),
				array(
					'title' => 'Leave a comment',
					'text'  => 'Reply on a news or blog post',
					'badge' => '+3 points',
				),
				array(
					'title' => 'Visit five days in a row',
					'text'  => 'Sign in each day this week',
					'badge' => '+10 points',
				),
				array(
					'title' => 'Complete your profile',
					'text'  => 'Add a photo and a short bio',
					'badge' => '+20 points',
				),
			),
		),
	),
	array(
		'loyalty-challenges',
		array(
			'title'     => 'Completed challenges',
			'text'      => 'Great work. You have cleared these.',
			'completed' => true,
			'items'     => array(
				array(
					'title'  => 'Registration',
					'text'   => 'Create your free account',
					'badge'  => '+50 points',
					'badge2' => '10 coins',
				),
				array(
					'title'  => 'First visit',
					'text'   => 'Sign in for the first time',
					'badge'  => '+2 points',
					'badge2' => '2 coins',
				),
			),
		),
	),
	array(
		'loyalty-promo',
		array(
			'eyebrow'   => 'Level up rewards',
			'title'     => 'A prize at every level',
			'text'      => 'Each new level unlocks a chance at the grand prize.',
			'label'     => 'Grand prize',
			'cardTitle' => 'Win a trip',
			'cardText'  => 'A new chance to win every time you level up.',
		),
	),
	array(
		'loyalty-rewards',
		array(
			'title' => 'Reward packages',
			'text'  => 'Spend your coins on a pack. Higher levels unlock better packs.',
			'items' => array(
				array(
					'badge' => 'Rookie',
					'title' => 'Rookie pack',
					'text'  => 'Prize: cap, socks and sticker set',
					'cost'  => '400 coins',
					'url'   => '#',
				),
				array(
					'badge' => 'Scout',
					'title' => 'Scout pack',
					'text'  => 'Prize: T-shirt and water bottle',
					'cost'  => '800 coins',
					'url'   => '#',
				),
				array(
					'badge' => 'Hunter',
					'title' => 'Hunter pack',
					'text'  => 'Prize: zip hoodie and bag',
					'cost'  => '1,200 coins',
					'url'   => '#',
				),
				array(
					'badge' => 'Seeker',
					'title' => 'Seeker pack',
					'text'  => 'Prize: backpack and charger',
					'cost'  => '2,000 coins',
					'url'   => '#',
				),
			),
		),
	),
	array(
		'faq',
		array(
			'title' => 'Rewards FAQ',
			'items' => array(
				array(
					'question' => 'Is the rewards programme free?',
					'answer'   => 'Completely free. There is no fee to join and nothing to buy.',
				),
				array(
					'question' => 'How do I redeem my rewards?',
					'answer'   => 'Choose a pack you have enough coins for and confirm your details. We ship it to you.',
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
