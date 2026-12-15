<?php
/**
 * Who wrote a page and who checked its facts.
 *
 * @package BlazingSun\Authors
 */

declare(strict_types=1);

namespace BlazingSun\Authors\Service;

use BlazingSun\Authors\Model\Author;

/**
 * A page uses the author and the fact checker chosen on its edit screen, or
 * the defaults from the settings. The logged-in user who saved the page plays no part.
 */
final class AuthorshipService {

	/**
	 * The author of a page, or null when it has none (content type not chosen, or no default set).
	 *
	 * @param int $post_id Page or post.
	 */
	public function author( int $post_id ): ?Author {
		return $this->pick( $post_id, Settings::META_AUTHOR, 'default_author', Author::ROLE_AUTHOR );
	}

	/**
	 * The fact checker of a page; always null when fact checkers are switched off in the settings.
	 *
	 * @param int $post_id Page or post.
	 */
	public function fact_checker( int $post_id ): ?Author {
		if ( ! Settings::get()['show_fact_checker'] ) {
			return null;
		}

		return $this->pick( $post_id, Settings::META_FACT_CHECKER, 'default_fact_checker', Author::ROLE_FACT_CHECKER );
	}

	/**
	 * Whether pages of this kind have an author.
	 *
	 * @param int $post_id Page or post.
	 */
	public function applies_to( int $post_id ): bool {
		return in_array( get_post_type( $post_id ), Settings::get()['post_types'], true );
	}

	/**
	 * The page's own choice when it is still a published person with that role, the default otherwise.
	 *
	 * @param int    $post_id Page or post.
	 * @param string $meta    Post meta holding the page's choice.
	 * @param string $setting Settings key of the default.
	 * @param string $role    Role the person must have.
	 */
	private function pick( int $post_id, string $meta, string $setting, string $role ): ?Author {
		if ( ! $this->applies_to( $post_id ) ) {
			return null;
		}
		foreach ( array( absint( get_post_meta( $post_id, $meta, true ) ), Settings::get()[ $setting ] ) as $id ) {
			$person = Author::find( $id );
			if ( null !== $person && $person->has_role( $role ) ) {
				return $person;
			}
		}

		return null;
	}
}
