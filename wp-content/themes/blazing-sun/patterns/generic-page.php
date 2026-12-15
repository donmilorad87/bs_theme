<?php
/**
 * Title: Generic content page
 * Slug: blazing-sun/generic-page
 * Categories: blazing-sun
 * Keywords: guide, article, pros, cons, steps, cards
 * Description: A long-form content page with demo text: contents bar, hero, fact cards, pros and cons, steps, tip, collapsible text, link cards and FAQ.
 * Post Types: page
 * Viewport Width: 1400
 *
 * @package BlazingSun
 */

// Block comments built from arrays: serialize_block_attributes() writes the exact JSON the editor saves.
$bs_blocks = array(
	array(
		'table-of-contents',
		array(),
	),
	array(
		'hero',
		array(
			'eyebrow' => 'Guide',
			'title'   => 'Page title goes here',
			'text'    => 'One or two sentences that say what the reader will learn on this page.',
		),
	),
	array(
		'cards',
		array(
			'title'   => 'Key facts',
			'columns' => '3',
			'items'   => array(
				array(
					'title' => 'Fact one',
					'text'  => 'A short fact with a number in it.',
				),
				array(
					'title' => 'Fact two',
					'text'  => 'Another thing worth knowing up front.',
				),
				array(
					'title' => 'Fact three',
					'text'  => 'The third thing readers ask about.',
				),
			),
		),
	),
	'<!-- wp:heading {"anchor":"the-main-section"} --><h2 class="wp-block-heading" id="the-main-section">The main section</h2><!-- /wp:heading -->',
	'<!-- wp:paragraph --><p>Start with the answer. Then explain it in plain language, one idea per paragraph.</p><!-- /wp:paragraph -->',
	array(
		'pros-cons',
		array(
			'title' => 'Pros and cons',
			'pros'  => array(
				array(
					'text' => 'The strongest point',
				),
				array(
					'text' => 'A second advantage',
				),
			),
			'cons'  => array(
				array(
					'text' => 'The main drawback',
				),
				array(
					'text' => 'Something to be aware of',
				),
			),
		),
	),
	array(
		'steps',
		array(
			'title' => 'How to get started',
			'items' => array(
				array(
					'title' => 'First step',
					'text'  => 'What to do first.',
				),
				array(
					'title' => 'Second step',
					'text'  => 'What to do next.',
				),
				array(
					'title' => 'Third step',
					'text'  => 'How to finish.',
				),
			),
		),
	),
	array(
		'callout',
		array(
			'variant' => 'tip',
			'title'   => 'Tip',
			'text'    => 'A short piece of advice that saves the reader time.',
		),
	),
	array(
		'collapsible-content',
		array(
			'title'       => 'Read the details',
			'description' => 'Longer background text that not every reader needs goes here.',
		),
	),
	array(
		'cards',
		array(
			'title'   => 'Related pages',
			'columns' => '3',
			'items'   => array(
				array(
					'title' => 'Related page one',
					'text'  => 'What the reader finds there.',
					'url'   => '#',
				),
				array(
					'title' => 'Related page two',
					'text'  => 'What the reader finds there.',
					'url'   => '#',
				),
				array(
					'title' => 'Related page three',
					'text'  => 'What the reader finds there.',
					'url'   => '#',
				),
			),
		),
	),
	array(
		'faq',
		array(
			'title' => 'Frequently asked questions',
			'items' => array(
				array(
					'question' => 'First question?',
					'answer'   => 'A short, direct answer.',
				),
				array(
					'question' => 'Second question?',
					'answer'   => 'A short, direct answer.',
				),
			),
		),
	),
	array(
		'social-share',
		array(),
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
