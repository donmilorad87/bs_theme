<?php
/**
 * The "summarize with AI" buttons.
 *
 * Expects $bs_ai_summary: heading, links (key, label, url).
 *
 * @package BlazingSun\AiSummary
 */

defined( 'ABSPATH' ) || exit;
?>
<aside class="bs-ai-summary" aria-label="<?php echo esc_attr( $bs_ai_summary['heading'] ); ?>">
	<span class="bs-ai-summary__title" aria-hidden="true"><?php echo esc_html( $bs_ai_summary['heading'] ); ?></span>
	<ul class="bs-ai-summary__list">
		<?php foreach ( $bs_ai_summary['links'] as $bs_ai_summary_link ) : ?>
			<li>
				<a class="bs-ai-summary__link" href="<?php echo esc_url( $bs_ai_summary_link['url'] ); ?>" target="_blank" rel="noopener noreferrer nofollow">
					<?php echo esc_html( $bs_ai_summary_link['label'] ); ?>
					<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'bs-ai-summary' ); ?></span>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
</aside>
