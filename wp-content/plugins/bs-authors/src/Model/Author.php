<?php
/**
 * One author or fact checker.
 *
 * @package BlazingSun\Authors
 */

declare(strict_types=1);

namespace BlazingSun\Authors\Model;

use WP_Post;

/**
 * A `bs_author` post: the title is the name, the content the full biography,
 * the featured image the photo; everything else is the profile stored in one
 * post meta. Reads and writes that data.
 */
final class Author {

	public const POST_TYPE = 'bs_author';
	public const META      = '_bs_authors_profile';

	public const ROLE_AUTHOR       = 'author';
	public const ROLE_FACT_CHECKER = 'fact_checker';
	public const ROLES             = array( self::ROLE_AUTHOR, self::ROLE_FACT_CHECKER );

	/**
	 * Profile links an author can have: key → name shown to visitors.
	 */
	public const SOCIALS = array(
		'linkedin'  => 'LinkedIn',
		'x'         => 'X',
		'facebook'  => 'Facebook',
		'instagram' => 'Instagram',
		'youtube'   => 'YouTube',
		'website'   => 'Website',
	);

	private const MAX_AUTHORS     = 200;
	private const MAX_TITLE       = 150;
	private const MAX_DESCRIPTION = 1000;
	private const MAX_EXPERTISE   = 20;

	/**
	 * Post ID.
	 *
	 * @var int
	 */
	private int $id = 0;

	/**
	 * False for a draft: not shown on the site and cannot be chosen.
	 *
	 * @var bool
	 */
	private bool $published = true;

	/**
	 * Full name.
	 *
	 * @var string
	 */
	private string $name = '';

	/**
	 * Job title, e.g. "Casino Editor".
	 *
	 * @var string
	 */
	private string $job_title = '';

	/**
	 * Short biography shown in the author card.
	 *
	 * @var string
	 */
	private string $description = '';

	/**
	 * What this person can be: author, fact checker or both.
	 *
	 * @var list<string>
	 */
	private array $roles = array( self::ROLE_AUTHOR );

	/**
	 * Profile links: key of SOCIALS → address.
	 *
	 * @var array<string,string>
	 */
	private array $socials = array();

	/**
	 * Topics the person knows about.
	 *
	 * @var list<string>
	 */
	private array $expertise = array();

	/**
	 * Address of the author's page.
	 *
	 * @var string
	 */
	private string $url = '';

	/**
	 * Address of the photo; empty without one.
	 *
	 * @var string
	 */
	private string $image = '';

	/**
	 * Loads a published author.
	 *
	 * @param int $id Post ID.
	 */
	public static function find( int $id ): ?self {
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post instanceof WP_Post || self::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}

		return self::from_post( $post );
	}

	/**
	 * Authors by name; only those with a role when one is given.
	 *
	 * @param string       $role     One of ROLES, or empty for everybody.
	 * @param list<string> $statuses Post statuses; the public site and the choosers only use published authors.
	 * @return list<self>
	 */
	public static function all( string $role = '', array $statuses = array( 'publish' ) ): array {
		$posts = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => $statuses,
				'posts_per_page'   => self::MAX_AUTHORS,
				'orderby'          => 'title',
				'order'            => 'ASC',
				'suppress_filters' => false,
			)
		);

		$authors = array();
		foreach ( $posts as $post ) {
			$author = self::from_post( $post );
			if ( '' === $role || $author->has_role( $role ) ) {
				$authors[] = $author;
			}
		}

		return $authors;
	}

	/**
	 * Builds the model from its post and stored profile.
	 *
	 * @param WP_Post $post Author post.
	 */
	private static function from_post( WP_Post $post ): self {
		$profile = self::sanitize_profile( get_post_meta( $post->ID, self::META, true ) );
		$image   = get_the_post_thumbnail_url( $post->ID, 'thumbnail' );

		$author = new self();
		$author->set_id( (int) $post->ID );
		$author->set_published( 'publish' === $post->post_status );
		$author->set_name( (string) $post->post_title );
		$author->set_job_title( $profile['job_title'] );
		$author->set_description( $profile['description'] );
		$author->set_roles( $profile['roles'] );
		$author->set_socials( $profile['socials'] );
		$author->set_expertise( $profile['expertise'] );
		$author->set_url( (string) get_permalink( $post->ID ) );
		$author->set_image( is_string( $image ) ? $image : '' );

		return $author;
	}

	/**
	 * Cleans a submitted or stored profile: known fields only, plain text, http(s) links.
	 *
	 * @param mixed $input Raw profile; `expertise` may be a list or one topic per line.
	 * @return array{job_title:string,description:string,roles:list<string>,socials:array<string,string>,expertise:list<string>}
	 */
	public static function sanitize_profile( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$roles = array_values( array_intersect( self::ROLES, isset( $input['roles'] ) && is_array( $input['roles'] ) ? $input['roles'] : array() ) );

		$socials = array();
		foreach ( array_keys( self::SOCIALS ) as $key ) {
			$url = isset( $input['socials'][ $key ] ) && is_string( $input['socials'][ $key ] ) ? esc_url_raw( $input['socials'][ $key ] ) : '';
			if ( '' !== $url ) {
				$socials[ $key ] = $url;
			}
		}

		$topics    = $input['expertise'] ?? array();
		$topics    = is_string( $topics ) ? explode( "\n", $topics ) : ( is_array( $topics ) ? $topics : array() );
		$expertise = array_filter( array_map( 'sanitize_text_field', array_filter( $topics, 'is_string' ) ) );

		return array(
			'job_title'   => mb_substr( sanitize_text_field( self::text( $input, 'job_title' ) ), 0, self::MAX_TITLE ),
			'description' => mb_substr( sanitize_textarea_field( self::text( $input, 'description' ) ), 0, self::MAX_DESCRIPTION ),
			// Somebody without a role could never be chosen.
			'roles'       => array() === $roles ? array( self::ROLE_AUTHOR ) : $roles,
			'socials'     => $socials,
			'expertise'   => array_slice( array_values( array_unique( $expertise ) ), 0, self::MAX_EXPERTISE ),
		);
	}

	/**
	 * A string field of the raw profile.
	 *
	 * @param array<mixed> $input Raw profile.
	 * @param string       $key   Field.
	 */
	private static function text( array $input, string $key ): string {
		return isset( $input[ $key ] ) && is_string( $input[ $key ] ) ? $input[ $key ] : '';
	}

	/**
	 * Stores the profile on the author's post.
	 */
	public function save(): void {
		update_post_meta(
			$this->id,
			self::META,
			self::sanitize_profile(
				array(
					'job_title'   => $this->job_title,
					'description' => $this->description,
					'roles'       => $this->roles,
					'socials'     => $this->socials,
					'expertise'   => $this->expertise,
				)
			)
		);
	}

	/**
	 * Whether this person can be chosen in a role.
	 *
	 * @param string $role One of ROLES.
	 */
	public function has_role( string $role ): bool {
		return in_array( $role, $this->roles, true );
	}

	/**
	 * Post ID.
	 */
	public function get_id(): int {
		return $this->id;
	}

	/**
	 * Sets the post ID.
	 *
	 * @param int $id Post ID.
	 */
	public function set_id( int $id ): void {
		$this->id = $id;
	}

	/**
	 * Whether the author is published.
	 */
	public function is_published(): bool {
		return $this->published;
	}

	/**
	 * Sets whether the author is published.
	 *
	 * @param bool $published False for a draft.
	 */
	public function set_published( bool $published ): void {
		$this->published = $published;
	}

	/**
	 * Full name.
	 */
	public function get_name(): string {
		return $this->name;
	}

	/**
	 * Sets the name.
	 *
	 * @param string $name Full name.
	 */
	public function set_name( string $name ): void {
		$this->name = $name;
	}

	/**
	 * Job title.
	 */
	public function get_job_title(): string {
		return $this->job_title;
	}

	/**
	 * Sets the job title.
	 *
	 * @param string $job_title Job title.
	 */
	public function set_job_title( string $job_title ): void {
		$this->job_title = $job_title;
	}

	/**
	 * Short biography.
	 */
	public function get_description(): string {
		return $this->description;
	}

	/**
	 * Sets the short biography.
	 *
	 * @param string $description Plain text.
	 */
	public function set_description( string $description ): void {
		$this->description = $description;
	}

	/**
	 * Roles.
	 *
	 * @return list<string>
	 */
	public function get_roles(): array {
		return $this->roles;
	}

	/**
	 * Sets the roles.
	 *
	 * @param list<string> $roles Values of ROLES.
	 */
	public function set_roles( array $roles ): void {
		$this->roles = $roles;
	}

	/**
	 * Profile links.
	 *
	 * @return array<string,string>
	 */
	public function get_socials(): array {
		return $this->socials;
	}

	/**
	 * Sets the profile links.
	 *
	 * @param array<string,string> $socials Key of SOCIALS → address.
	 */
	public function set_socials( array $socials ): void {
		$this->socials = $socials;
	}

	/**
	 * Topics the person knows about.
	 *
	 * @return list<string>
	 */
	public function get_expertise(): array {
		return $this->expertise;
	}

	/**
	 * Sets the topics.
	 *
	 * @param list<string> $expertise Topics.
	 */
	public function set_expertise( array $expertise ): void {
		$this->expertise = $expertise;
	}

	/**
	 * Address of the author's page.
	 */
	public function get_url(): string {
		return $this->url;
	}

	/**
	 * Sets the address of the author's page.
	 *
	 * @param string $url Address.
	 */
	public function set_url( string $url ): void {
		$this->url = $url;
	}

	/**
	 * Address of the photo.
	 */
	public function get_image(): string {
		return $this->image;
	}

	/**
	 * Sets the address of the photo.
	 *
	 * @param string $image Address, or empty.
	 */
	public function set_image( string $image ): void {
		$this->image = $image;
	}
}
