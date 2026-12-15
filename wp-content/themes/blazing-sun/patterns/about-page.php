<?php
/**
 * Title: About page
 * Slug: blazing-sun/about-page
 * Categories: blazing-sun
 * Keywords: about, timeline, content boxes, faq
 * Description: A complete about page with demo text: hero, timeline, how-we-work boxes, mission, editorial independence and FAQ.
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
			'eyebrow' => 'About us',
			'title'   => 'Clear, honest, checked',
			'text'    => 'We help readers decide with independent reviews and guides that stay up to date.',
		),
	),
	array(
		'timeline',
		array(
			'title' => 'Our story',
			'text'  => 'Key moments since we launched.',
			'items' => array(
				array(
					'date'  => '2019',
					'title' => 'We launch',
					'text'  => 'The first guides go live.',
				),
				array(
					'date'  => '2021',
					'title' => 'A real team',
					'text'  => 'The first full-time editor joins and we write down our editorial rules.',
				),
				array(
					'date'  => '2023',
					'title' => 'Fact-checking for everything',
					'text'  => 'Every page gets a second reader before it is published.',
				),
				array(
					'date'  => '2026',
					'title' => 'Today',
					'text'  => 'A growing team with the same promise.',
				),
			),
		),
	),
	array(
		'content-boxes',
		array(
			'title'       => 'How we work',
			'text'        => 'The standards behind every page.',
			'showAnchors' => true,
			'items'       => array(
				array(
					'title'   => 'Independent reviews',
					'content' => 'Writers try the products, read the terms and score each one on the same checklist.',
				),
				array(
					'title'   => 'Fact-checked',
					'content' => 'A second person checks facts, numbers and tone before a page goes live.',
				),
				array(
					'title'   => 'Kept up to date',
					'content' => 'Pages are reviewed on a schedule and show the date they were last checked.',
				),
			),
		),
	),
	'<!-- wp:heading {"anchor":"our-mission"} --><h2 class="wp-block-heading" id="our-mission">Our mission</h2><!-- /wp:heading -->',
	'<!-- wp:paragraph --><p>Offers are full of fine print. Our job is to read it for you, test things ourselves and show you the result in plain language.</p><!-- /wp:paragraph -->',
	'<!-- wp:heading {"anchor":"how-we-make-money"} --><h2 class="wp-block-heading" id="how-we-make-money">How we make money</h2><!-- /wp:heading -->',
	'<!-- wp:paragraph --><p>We may earn a commission when you buy through our links. This never changes our scores or rankings: everything is tested on the same checklist.</p><!-- /wp:paragraph -->',
	array(
		'callout',
		array(
			'variant' => 'highlight',
			'title'   => 'Independent editorial team',
			'text'    => 'Our editors decide what we publish. Nobody can pay for a better review or a higher place in our lists.',
		),
	),
	'<!-- wp:heading {"anchor":"meet-the-team"} --><h2 class="wp-block-heading" id="meet-the-team">Meet the team</h2><!-- /wp:heading -->',
	'<!-- wp:paragraph --><p>Our writers and editors have years of experience. Every page shows who wrote it and who checked it.</p><!-- /wp:paragraph -->',
	array(
		'team-members',
		array(),
	),
	array(
		'faq',
		array(
			'title' => 'Frequently asked questions',
			'items' => array(
				array(
					'question' => 'Who writes your content?',
					'answer'   => 'In-house writers and editors. Each page shows its author.',
				),
				array(
					'question' => 'Can a company pay for a better review?',
					'answer'   => 'No. Commercial relationships never change the checklist or the published score.',
				),
				array(
					'question' => 'How do I report a mistake?',
					'answer'   => 'Use the contact page. Corrections are handled within two working days.',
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
