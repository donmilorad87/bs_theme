<?php
/**
 * AuthorTreeBuilder — format author archive entries into sitemap tree items.
 *
 * @package BlazingSun\Seo\Sitemap\Tree
 */

declare(strict_types=1);

namespace BlazingSun\Seo\Sitemap\Tree;

use BlazingSun\Seo\Language\LanguageAuthorResolver;

final class AuthorTreeBuilder {

	private const MAX_ITEMS = 500;

	public function __construct( private readonly LanguageAuthorResolver $authors ) {}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function build( string $iso2 ): array {
		$author_ids = $this->authors->author_ids( $iso2, self::MAX_ITEMS );
		$out        = array();
		$count      = 0;

		foreach ( $author_ids as $author_id ) {
			if ( $count >= self::MAX_ITEMS ) {
				break;
			}
			++$count;

			$user = get_userdata( $author_id );
			if ( ! $user ) {
				continue;
			}

			$lastmod = $this->authors->last_modified( $author_id, $iso2 );

			$out[] = array(
				'id'         => $author_id,
				'title'      => $user->display_name,
				'url'        => $this->authors->author_url( $author_id, $iso2 ),
				'edit_url'   => get_edit_user_link( $author_id ),
				'priority'   => 'auto',
				'changefreq' => 'auto',
				'excluded'   => false,
				'lastmod'    => '' !== $lastmod ? $lastmod : '',
			);
		}
		return $out;
	}
}
