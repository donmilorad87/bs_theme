<?php
/**
 * Title: Loyalty landing page
 * Slug: blazing-sun/loyalty-landing
 * Categories: blazing-sun
 * Keywords: loyalty, landing, rewards
 * Description: A full loyalty landing page with demo text: banner, ways to earn, reward packs, levels, grand prize, member perks and FAQ.
 * Post Types: page
 * Viewport Width: 1400
 *
 * @package BlazingSun
 */

// Block comments built from arrays: serialize_block_attributes() writes the exact JSON the editor saves.
$bs_blocks = array(
	array(
		'loyalty-banner',
		array(
			'eyebrow'    => 'Blazing Sun Rewards',
			'title'      => 'Read. <mark>Earn points.</mark> Get rewarded.',
			'text'       => 'Join thousands of members who collect points for the things they already do here. It is free.',
			'buttonText' => 'Join now',
			'buttonUrl'  => '#',
			'items'      => array(
				array(
					'text' => 'Free to join',
				),
				array(
					'text' => 'No purchase needed',
				),
				array(
					'text' => 'Points never expire',
				),
			),
		),
	),
	array(
		'loyalty-earn',
		array(
			'eyebrow' => 'Earn as you go',
			'title'   => 'How to earn points',
			'text'    => 'Collect points for the things you already do, then watch your level climb.',
			'items'   => array(
				array(
					'title'  => 'Registration',
					'text'   => 'Create your free account',
					'badge'  => '+50 points',
					'badge2' => '10 coins',
				),
				array(
					'title'  => 'Daily visit',
					'text'   => 'Sign in every day',
					'badge'  => '+2 points',
					'badge2' => '2 coins',
				),
				array(
					'title'  => 'Write a review',
					'text'   => 'Rate something you tried',
					'badge'  => '+6 points',
					'badge2' => '3 coins',
				),
				array(
					'title'  => 'Comment',
					'text'   => 'Reply on news or blog posts',
					'badge'  => '+3 points',
					'badge2' => '1 coin',
				),
				array(
					'title'  => 'Share',
					'text'   => 'Send a page to a friend',
					'badge'  => '+2 points',
					'badge2' => '2 coins',
				),
			),
		),
	),
	array(
		'loyalty-packs',
		array(
			'title' => 'Why join today',
			'text'  => 'Spend your coins on rewards that are worth it.',
			'items' => array(
				array(
					'badge' => '400 coins',
					'title' => 'Rookie pack',
					'list'  => 'Cap
Socks
Sticker set',
				),
				array(
					'badge' => '1,200 coins',
					'title' => 'Hunter pack',
					'list'  => 'Zip hoodie
Drawstring bag
Steel straw
Lunchbox',
				),
				array(
					'badge' => '2,000 coins',
					'title' => 'Seeker pack',
					'list'  => 'Backpack
Beanie
Coffee cup
Foldable charger',
				),
			),
		),
	),
	array(
		'loyalty-journey',
		array(
			'eyebrow' => 'Level up',
			'title'   => 'Your journey',
			'text'    => 'Earn points with every action and rise through five levels.',
			'items'   => array(
				array(
					'title'  => 'Rookie',
					'points' => '0 points',
					'text'   => 'Your starting point',
				),
				array(
					'title'  => 'Scout',
					'points' => '1,500 points',
					'text'   => '1.3x points and a 50 coin bonus',
				),
				array(
					'title'  => 'Hunter',
					'points' => '6,000 points',
					'text'   => '1.6x points and a 100 coin bonus',
				),
				array(
					'title'  => 'Seeker',
					'points' => '20,000 points',
					'text'   => '2x points and a 150 coin bonus',
				),
				array(
					'title'  => 'Master',
					'points' => '75,000 points',
					'text'   => '2.5x points and a 250 coin bonus',
				),
			),
		),
	),
	array(
		'loyalty-promo',
		array(
			'eyebrow'   => 'Level up rewards',
			'title'     => 'A prize at every level',
			'text'      => 'Each new level unlocks a chance at the grand prize, or take your guaranteed pack. Your level, your choice.',
			'label'     => 'Grand prize',
			'cardTitle' => 'Win a trip',
			'cardText'  => 'A new chance to win every time you level up.',
		),
	),
	array(
		'loyalty-perks',
		array(
			'eyebrow' => 'The perks',
			'title'   => 'Everything members unlock',
			'items'   => array(
				array(
					'text' => 'Exclusive offers',
				),
				array(
					'text' => 'Honest reviews',
				),
				array(
					'text' => 'Verified deals',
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
					'question' => 'Do points expire?',
					'answer'   => 'No. Your points stay in your account for as long as you remain an active member.',
				),
				array(
					'question' => 'How do I redeem my rewards?',
					'answer'   => 'Once you have enough coins, open the rewards section, choose your pack and confirm your details. We ship it to you.',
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
