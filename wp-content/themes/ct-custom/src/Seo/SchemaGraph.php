<?php
/**
 * SchemaGraph Trait
 *
 * Outputs unified JSON-LD @graph containing Organization, WebSite,
 * BreadcrumbList, and per-page schema (WebPage, Article, FAQ, etc.).
 *
 * Replaces the separate breadcrumb_schema + contact_point_schema output.
 *
 * @package BS_Custom
 */

namespace BSCustom\Seo;

trait SchemaGraph {

	/**
	 * Output unified JSON-LD @graph.
	 *
	 * Hooked on `wp_head` priority 5.
	 *
	 * @return void
	 */
	public function output_schema_graph() {
		assert( function_exists( 'wp_json_encode' ), 'wp_json_encode must exist' );
		assert( function_exists( 'home_url' ), 'home_url must exist' );

		$graph = array();

		$org = $this->build_organization_schema();
		if ( ! empty( $org ) ) {
			$graph[] = $org;
		}

		$website = $this->build_website_schema();
		if ( ! empty( $website ) ) {
			$graph[] = $website;
		}

		$breadcrumb_list = $this->build_breadcrumb_list_schema();
		if ( ! empty( $breadcrumb_list ) ) {
			$graph[] = $breadcrumb_list;
		}

		$page_schema = $this->build_page_schema();
		if ( ! empty( $page_schema ) ) {
			if ( isset( $page_schema[0] ) ) {
				$graph = array_merge( $graph, $page_schema );
			} else {
				$graph[] = $page_schema;
			}
		}

		if ( empty( $graph ) ) {
			return;
		}

		$schema = array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);

		$json = wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );

		if ( $json ) {
			echo '<script type="application/ld+json">' . "\n";
			echo $json . "\n";
			echo '</script>' . "\n";
		}
	}

	/**
	 * Build Organization schema node.
	 *
	 * Migrated from TemplateFunctions::contact_point_schema().
	 *
	 * @return array Organization schema or empty array.
	 */
	public function build_organization_schema() {
		assert( function_exists( 'get_bloginfo' ), 'WordPress must be loaded' );

		$cached = get_transient( 'bs_seo_org_schema' );
		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		$kg_type = get_option( 'bs_seo_global_knowledge_graph_type', 'Organization' );
		$org_name = get_option( 'bs_seo_global_org_name', '' );

		if ( '' === $org_name ) {
			$org_name = get_bloginfo( 'name' );
		}

		$org_url = get_option( 'bs_seo_global_org_url', '' );
		if ( '' === $org_url ) {
			$org_url = home_url( '/' );
		}

		$schema = array(
			'@type' => $kg_type,
			'@id'   => home_url( '/#organization' ),
			'name'  => $org_name,
			'url'   => $org_url,
		);

		$description = get_theme_mod( 'bs_site_description', '' );
		if ( '' !== $description ) {
			$schema['description'] = $description;
		}

		/* Logo */
		$org_logo = get_option( 'bs_seo_global_org_logo', '' );
		if ( '' === $org_logo ) {
			$logo_id = get_theme_mod( 'custom_logo', 0 );
			if ( $logo_id ) {
				$org_logo = wp_get_attachment_url( $logo_id );
			}
		}

		if ( '' !== $org_logo && false !== $org_logo ) {
			$schema['logo'] = array(
				'@type' => 'ImageObject',
				'url'   => $org_logo,
			);
		}

		/* sameAs from social networks */
		$same_as = $this->build_schema_same_as();
		if ( ! empty( $same_as ) ) {
			$schema['sameAs'] = $same_as;
		}

		/* Contact point from theme option */
		$cp_raw = get_option( 'bs_custom_contact_point', '' );
		$cp     = json_decode( stripslashes( $cp_raw ) );

		if ( $cp ) {
			$contact_type = isset( $cp->contact_type ) ? $cp->contact_type : 'customer service';

			$contact_point = array(
				'@type'       => 'ContactPoint',
				'contactType' => $contact_type,
			);

			if ( ! empty( $cp->telephone ) ) {
				$contact_point['telephone'] = $cp->telephone;
			}
			if ( ! empty( $cp->email ) ) {
				$contact_point['email'] = $cp->email;
			}

			$schema['contactPoint'] = array( $contact_point );

			$address = isset( $cp->address ) && is_object( $cp->address ) ? $cp->address : null;
			if ( $address ) {
				$postal = array( '@type' => 'PostalAddress' );
				$street_parts = array();

				if ( ! empty( $address->street_number ) ) {
					$street_parts[] = $address->street_number;
				}
				if ( ! empty( $address->street_address ) ) {
					$street_parts[] = $address->street_address;
				}
				if ( ! empty( $street_parts ) ) {
					$postal['streetAddress'] = implode( ' ', $street_parts );
				}
				if ( ! empty( $address->city ) ) {
					$postal['addressLocality'] = $address->city;
				}
				if ( ! empty( $address->state ) ) {
					$postal['addressRegion'] = $address->state;
				}
				if ( ! empty( $address->postal_code ) ) {
					$postal['postalCode'] = $address->postal_code;
				}
				if ( ! empty( $address->country ) ) {
					$postal['addressCountry'] = $address->country;
				}

				$schema['address'] = $postal;
			}
		}

		set_transient( 'bs_seo_org_schema', $schema, 3600 );

		return $schema;
	}

	/**
	 * Build WebSite schema node with SearchAction.
	 *
	 * @return array WebSite schema.
	 */
	public function build_website_schema() {
		assert( function_exists( 'get_bloginfo' ), 'WordPress must be loaded' );

		$name        = $this->get_og_site_name();
		$description = SeoMetaHelper::get( 0, 'description' );
		if ( '' === $description ) {
			$description = get_bloginfo( 'description', 'display' );
		}

		return array(
			'@type'         => 'WebSite',
			'@id'           => home_url( '/#website' ),
			'url'           => home_url( '/' ),
			'name'          => $name,
			'description'   => $description,
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => array(
					'@type'        => 'EntryPoint',
					'urlTemplate'  => home_url( '/?s={search_term_string}' ),
				),
				'query-input' => 'required name=search_term_string',
			),
		);
	}

	/**
	 * Build BreadcrumbList schema node.
	 *
	 * @return array BreadcrumbList schema or empty array.
	 */
	public function build_breadcrumb_list_schema() {
		$enabled = get_option( 'bs_seo_global_breadcrumb_enabled', '' );
		if ( ! $this->is_truthy_option( $enabled ) ) {
			return array();
		}

		$breadcrumbs = Breadcrumbs::instance();
		$items       = $breadcrumbs->get_items();
		$count       = count( $items );
		$max_items   = 20;

		if ( 0 === $count ) {
			return array();
		}

		$list_elements = array();

		for ( $i = 0; $i < $count && $i < $max_items; $i++ ) {
			$element = array(
				'@type'    => 'ListItem',
				'position' => $i + 1,
				'name'     => $items[ $i ]['label'],
			);

			if ( isset( $items[ $i ]['url'] ) ) {
				$element['item'] = array( '@id' => $items[ $i ]['url'] );
			}

			$list_elements[] = $element;
		}

		return array(
			'@type'           => 'BreadcrumbList',
			'@id'             => $this->get_breadcrumb_schema_id(),
			'itemListElement' => $list_elements,
		);
	}

	/**
	 * Build per-page schema node based on bs_seo_schema_type meta.
	 *
	 * @return array Page schema or empty array.
	 */
	public function build_page_schema() {
		if ( ! is_singular() ) {
			return array();
		}

		$post_id = (int) get_the_ID();
		$post    = get_post( $post_id );

		if ( ! $post ) {
			return array();
		}

		$page_url        = $this->resolve_page_url( $post_id );
		$seo_title       = $this->resolve_seo_title( $post_id );
		$seo_description = $this->resolve_seo_description( $post_id );
		$og_image        = $this->resolve_og_image( $post_id );
		$breadcrumbs_on  = $this->should_show_breadcrumb_schema();

		$schema_nodes = array();

		$schema_type_meta = SeoMetaHelper::get( $post_id, 'schema_type' );
		if ( ! is_string( $schema_type_meta ) ) {
			$schema_type_meta = '';
		}

		$custom_type = $this->resolve_custom_schema_type( $schema_type_meta );

		$blog_config = $this->get_blog_block_config( $post );
		if ( $blog_config['is_blog'] ) {
			$collection_id = $this->build_schema_id( $page_url, 'CollectionPage' );
			$collection_schema = $this->build_webpage_schema_node(
				$post_id,
				$post,
				$page_url,
				'CollectionPage',
				$collection_id,
				$seo_title,
				$seo_description,
				$og_image,
				$breadcrumbs_on
			);

			$item_list = $this->build_blog_item_list_schema( $post_id, $page_url, $blog_config );
			if ( ! empty( $item_list ) && isset( $item_list['@id'] ) ) {
				$collection_schema['mainEntity'] = array( '@id' => $item_list['@id'] );
			}

			if ( '' !== $custom_type ) {
				$custom_schema = $this->build_generic_schema_node(
					$post_id,
					$post,
					$page_url,
					$custom_type,
					$this->build_schema_id( $page_url, $custom_type ),
					$collection_id,
					$seo_title,
					$seo_description,
					$og_image
				);
				$custom_schema = $this->apply_custom_schema_data( $custom_schema, $post_id );
				$schema_nodes[] = $collection_schema;
				$schema_nodes[] = $custom_schema;
			} else {
				$collection_schema = $this->apply_custom_schema_data( $collection_schema, $post_id );
				$schema_nodes[] = $collection_schema;
			}

			if ( ! empty( $item_list ) ) {
				$schema_nodes[] = $item_list;
			}

			return $schema_nodes;
		}

		$webpage_id = $this->build_schema_id( $page_url, 'WebPage' );
		$webpage_schema = $this->build_webpage_schema_node(
			$post_id,
			$post,
			$page_url,
			'WebPage',
			$webpage_id,
			$seo_title,
			$seo_description,
			$og_image,
			$breadcrumbs_on
		);

		if ( 'post' === $post->post_type ) {
			$article_type   = $this->resolve_article_type( $schema_type_meta );
			$article_id     = $this->build_schema_id( $page_url, $article_type );
			$article_schema = $this->build_article_schema_node(
				$post_id,
				$post,
				$page_url,
				$article_type,
				$article_id,
				$webpage_id,
				$seo_title,
				$seo_description,
				$og_image
			);

			$schema_nodes[] = $webpage_schema;

			if ( '' !== $custom_type && ! $this->is_article_type( $custom_type ) ) {
				$custom_schema = $this->build_generic_schema_node(
					$post_id,
					$post,
					$page_url,
					$custom_type,
					$this->build_schema_id( $page_url, $custom_type ),
					$webpage_id,
					$seo_title,
					$seo_description,
					$og_image
				);
				$custom_schema = $this->apply_custom_schema_data( $custom_schema, $post_id );
				$schema_nodes[] = $custom_schema;
			} else {
				$article_schema = $this->apply_custom_schema_data( $article_schema, $post_id );
			}

			$schema_nodes[] = $article_schema;

			return $schema_nodes;
		}

		if ( '' !== $custom_type ) {
			$custom_schema = $this->build_generic_schema_node(
				$post_id,
				$post,
				$page_url,
				$custom_type,
				$this->build_schema_id( $page_url, $custom_type ),
				$webpage_id,
				$seo_title,
				$seo_description,
				$og_image
			);
			$custom_schema = $this->apply_custom_schema_data( $custom_schema, $post_id );
			$schema_nodes[] = $webpage_schema;
			$schema_nodes[] = $custom_schema;
			return $schema_nodes;
		}

		$webpage_schema = $this->apply_custom_schema_data( $webpage_schema, $post_id );
		$schema_nodes[] = $webpage_schema;

		return $schema_nodes;
	}

	/**
	 * Check if breadcrumbs should be included in schema.
	 *
	 * @return bool
	 */
	private function should_show_breadcrumb_schema() {
		$enabled = get_option( 'bs_seo_global_breadcrumb_enabled', '' );
		if ( ! $this->is_truthy_option( $enabled ) ) {
			return false;
		}

		$items = Breadcrumbs::instance()->get_items();

		return ! empty( $items );
	}

	/**
	 * Resolve breadcrumb schema @id for the current page.
	 *
	 * @return string
	 */
	private function get_breadcrumb_schema_id() {
		if ( is_singular() ) {
			$post_id = (int) get_the_ID();
			if ( $post_id > 0 ) {
				$page_url = $this->resolve_page_url( $post_id );
				if ( '' !== $page_url ) {
					return $page_url . '#breadcrumb';
				}
			}
		}

		return home_url( '/#breadcrumb' );
	}

	/**
	 * Normalize option values to a boolean flag.
	 *
	 * @param mixed $value Option value.
	 * @return bool
	 */
	private function is_truthy_option( $value ) {
		if ( is_string( $value ) ) {
			$normalized = strtolower( trim( $value ) );
			if ( '' === $normalized ) {
				return false;
			}
			if ( in_array( $normalized, array( '0', 'off', 'false', 'no' ), true ) ) {
				return false;
			}
			return true;
		}

		return ! empty( $value );
	}

	/**
	 * Resolve the current paged value.
	 *
	 * @return int
	 */
	private function get_current_paged() {
		$paged = 0;
		$page  = 0;

		if ( function_exists( 'get_query_var' ) ) {
			$paged = (int) get_query_var( 'paged', 0 );
			$page  = (int) get_query_var( 'page', 0 );
		}

		return max( 1, $paged, $page );
	}

	/**
	 * Resolve the Open Graph site name.
	 *
	 * @return string
	 */
	private function get_og_site_name() {
		$og_site_name = get_option( 'bs_seo_global_og_site_name', '' );

		if ( '' === $og_site_name ) {
			$og_site_name = get_bloginfo( 'name' );
		}

		return $og_site_name;
	}

	/**
	 * Resolve SEO title (template-aware).
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private function resolve_seo_title( $post_id ) {
		$seo_title = SeoMetaHelper::get( $post_id, 'title' );

		if ( '' !== $seo_title && false !== strpos( $seo_title, '%%' ) ) {
			$seo_title = SeoMetaHelper::resolveTitle( $seo_title, $post_id );
		}

		if ( '' === $seo_title ) {
			$seo_title = SeoMetaHelper::get( $post_id, 'og_title' );
		}

		if ( '' === $seo_title ) {
			$seo_title = get_the_title( $post_id );
		}

		if ( '' === $seo_title ) {
			$seo_title = $this->get_og_site_name();
		}

		return $seo_title;
	}

	/**
	 * Resolve SEO description with fallbacks.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private function resolve_seo_description( $post_id ) {
		$description = SeoMetaHelper::get( $post_id, 'description' );

		if ( '' === $description ) {
			$description = SeoMetaHelper::get( $post_id, 'og_description' );
		}

		if ( '' === $description && $post_id > 0 ) {
			$post = get_post( $post_id );
			if ( $post && ! empty( $post->post_content ) ) {
				$excerpt = wp_strip_all_tags( $post->post_content );
				if ( mb_strlen( $excerpt ) > 160 ) {
					$excerpt = mb_substr( $excerpt, 0, 157 ) . '...';
				}
				$description = $excerpt;
			}
		}

		if ( '' === $description ) {
			$description = get_bloginfo( 'description', 'display' );
		}

		return $description;
	}

	/**
	 * Resolve Open Graph image.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private function resolve_og_image( $post_id ) {
		$og_image = SeoMetaHelper::get( $post_id, 'og_image' );

		if ( '' === $og_image && $post_id > 0 && has_post_thumbnail( $post_id ) ) {
			$og_image = get_the_post_thumbnail_url( $post_id, 'large' );
		}

		if ( '' === $og_image ) {
			$default = get_option( 'bs_seo_global_default_og_image', '' );
			if ( '' !== $default ) {
				$og_image = $default;
			}
		}

		if ( '' === $og_image ) {
			$logo_id  = (int) get_theme_mod( 'custom_logo', 0 );
			$logo_url = '';

			if ( $logo_id > 0 && function_exists( 'wp_get_attachment_image_url' ) ) {
				$logo_url = wp_get_attachment_image_url( $logo_id, 'full' );
			}

			if ( '' !== $logo_url ) {
				$og_image = $logo_url;
			}
		}

		return $og_image;
	}

	/**
	 * Resolve the current page URL (canonical-aware).
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private function resolve_page_url( $post_id ) {
		$paged = $this->get_current_paged();
		if ( $paged > 1 && function_exists( 'get_pagenum_link' ) ) {
			return get_pagenum_link( $paged );
		}

		$canonical = SeoMetaHelper::get( $post_id, 'canonical' );
		if ( '' !== $canonical ) {
			return $canonical;
		}

		return get_permalink( $post_id );
	}

	/**
	 * Resolve custom schema type from meta.
	 *
	 * @param string $schema_type Schema type meta.
	 * @return string
	 */
	private function resolve_custom_schema_type( $schema_type ) {
		if ( '' === $schema_type || 'none' === $schema_type ) {
			return '';
		}

		if ( in_array( $schema_type, array( 'WebPage', 'CollectionPage' ), true ) ) {
			return '';
		}

		return $schema_type;
	}

	/**
	 * Resolve article schema type from meta.
	 *
	 * @param string $schema_type Schema type meta.
	 * @return string
	 */
	private function resolve_article_type( $schema_type ) {
		if ( $this->is_article_type( $schema_type ) ) {
			return $schema_type;
		}

		return 'Article';
	}

	/**
	 * Check if schema type is an article variant.
	 *
	 * @param string $schema_type Schema type.
	 * @return bool
	 */
	private function is_article_type( $schema_type ) {
		return in_array( $schema_type, array( 'Article', 'BlogPosting', 'NewsArticle' ), true );
	}

	/**
	 * Build a schema @id for a given type.
	 *
	 * @param string $page_url Page URL.
	 * @param string $schema_type Schema type.
	 * @return string
	 */
	private function build_schema_id( $page_url, $schema_type ) {
		$suffix = $this->schema_id_suffix_from_type( $schema_type );
		return $page_url . '#' . $suffix;
	}

	/**
	 * Map schema types to @id suffixes.
	 *
	 * @param string $schema_type Schema type.
	 * @return string
	 */
	private function schema_id_suffix_from_type( $schema_type ) {
		$map = array(
			'WebPage'       => 'webpage',
			'CollectionPage' => 'collection',
			'Article'       => 'article',
			'BlogPosting'   => 'article',
			'NewsArticle'   => 'article',
		);

		if ( isset( $map[ $schema_type ] ) ) {
			return $map[ $schema_type ];
		}

		$suffix = strtolower( preg_replace( '/[^a-z0-9]+/', '', $schema_type ) );

		return '' !== $suffix ? $suffix : 'schema';
	}

	/**
	 * Build a WebPage/CollectionPage schema node.
	 *
	 * @param int     $post_id Post ID.
	 * @param \WP_Post $post Post object.
	 * @param string  $page_url Page URL.
	 * @param string  $schema_type Schema type.
	 * @param string  $schema_id Schema @id.
	 * @param string  $seo_title SEO title.
	 * @param string  $seo_description SEO description.
	 * @param string  $og_image OG image URL.
	 * @param bool    $breadcrumbs_on Breadcrumbs enabled flag.
	 * @return array
	 */
	private function build_webpage_schema_node( $post_id, $post, $page_url, $schema_type, $schema_id, $seo_title, $seo_description, $og_image, $breadcrumbs_on ) {
		$schema = array(
			'@type'    => $schema_type,
			'@id'      => $schema_id,
			'url'      => $page_url,
			'name'     => $seo_title,
			'isPartOf' => array( '@id' => home_url( '/#website' ) ),
		);

		if ( '' !== $seo_description ) {
			$schema['description'] = $seo_description;
		}

		if ( $breadcrumbs_on ) {
			$schema['breadcrumb'] = array( '@id' => $this->get_breadcrumb_schema_id() );
		}

		if ( '' !== $og_image ) {
			$schema['primaryImageOfPage'] = array(
				'@type' => 'ImageObject',
				'url'   => $og_image,
			);
		}

		if ( isset( $post->post_date ) && '' !== $post->post_date ) {
			$schema['datePublished'] = $post->post_date;
		}
		if ( isset( $post->post_modified ) && '' !== $post->post_modified ) {
			$schema['dateModified'] = $post->post_modified;
		}

		$schema['publisher'] = array( '@id' => home_url( '/#organization' ) );

		return $schema;
	}

	/**
	 * Build an Article schema node.
	 *
	 * @param int     $post_id Post ID.
	 * @param \WP_Post $post Post object.
	 * @param string  $page_url Page URL.
	 * @param string  $schema_type Schema type.
	 * @param string  $schema_id Schema @id.
	 * @param string  $webpage_id WebPage @id.
	 * @param string  $seo_title SEO title.
	 * @param string  $seo_description SEO description.
	 * @param string  $og_image OG image URL.
	 * @return array
	 */
	private function build_article_schema_node( $post_id, $post, $page_url, $schema_type, $schema_id, $webpage_id, $seo_title, $seo_description, $og_image ) {
		$schema = array(
			'@type'           => $schema_type,
			'@id'             => $schema_id,
			'url'             => $page_url,
			'headline'        => $seo_title,
			'isPartOf'        => array( '@id' => home_url( '/#website' ) ),
			'mainEntityOfPage' => array( '@id' => $webpage_id ),
			'author'          => array( '@id' => home_url( '/#organization' ) ),
			'publisher'       => array( '@id' => home_url( '/#organization' ) ),
		);

		if ( '' !== $seo_description ) {
			$schema['description'] = $seo_description;
		}

		if ( '' !== $og_image ) {
			$schema['image'] = $og_image;
		}

		if ( isset( $post->post_date ) && '' !== $post->post_date ) {
			$schema['datePublished'] = $post->post_date;
		}
		if ( isset( $post->post_modified ) && '' !== $post->post_modified ) {
			$schema['dateModified'] = $post->post_modified;
		}

		if ( $this->is_article_type( $schema_type ) ) {
			$content    = isset( $post->post_content ) ? $post->post_content : '';
			$word_count = str_word_count( wp_strip_all_tags( $content ) );

			if ( $word_count > 0 ) {
				$schema['wordCount'] = $word_count;
			}
		}

		return $schema;
	}

	/**
	 * Build a generic schema node for custom types.
	 *
	 * @param int     $post_id Post ID.
	 * @param \WP_Post $post Post object.
	 * @param string  $page_url Page URL.
	 * @param string  $schema_type Schema type.
	 * @param string  $schema_id Schema @id.
	 * @param string  $webpage_id WebPage @id.
	 * @param string  $seo_title SEO title.
	 * @param string  $seo_description SEO description.
	 * @param string  $og_image OG image URL.
	 * @return array
	 */
	private function build_generic_schema_node( $post_id, $post, $page_url, $schema_type, $schema_id, $webpage_id, $seo_title, $seo_description, $og_image ) {
		$schema = array(
			'@type'           => $schema_type,
			'@id'             => $schema_id,
			'url'             => $page_url,
			'name'            => $seo_title,
			'isPartOf'        => array( '@id' => home_url( '/#website' ) ),
			'mainEntityOfPage' => array( '@id' => $webpage_id ),
		);

		if ( '' !== $seo_description ) {
			$schema['description'] = $seo_description;
		}

		if ( '' !== $og_image ) {
			$schema['image'] = $og_image;
		}

		if ( isset( $post->post_date ) && '' !== $post->post_date ) {
			$schema['datePublished'] = $post->post_date;
		}
		if ( isset( $post->post_modified ) && '' !== $post->post_modified ) {
			$schema['dateModified'] = $post->post_modified;
		}

		return $schema;
	}

	/**
	 * Apply custom schema JSON-LD data if provided.
	 *
	 * @param array $schema Base schema.
	 * @param int   $post_id Post ID.
	 * @return array
	 */
	private function apply_custom_schema_data( array $schema, $post_id ) {
		$custom_data = SeoMetaHelper::get( $post_id, 'schema_data' );
		if ( '' === $custom_data ) {
			return $schema;
		}

		$decoded = json_decode( $custom_data, true );
		if ( ! is_array( $decoded ) ) {
			return $schema;
		}

		$max_fields  = 30;
		$field_count = 0;

		foreach ( $decoded as $key => $value ) {
			if ( $field_count >= $max_fields ) {
				break;
			}
			$field_count++;

			if ( '' !== $value && ! isset( $schema[ $key ] ) ) {
				$schema[ $key ] = $value;
			}
		}

		return $schema;
	}

	/**
	 * Detect blog block configuration on the current page.
	 *
	 * @param \WP_Post $post Post object.
	 * @return array
	 */
	private function get_blog_block_config( $post ) {
		$config = array(
			'is_blog'          => false,
			'per_page'         => 16,
			'fixed_category_id' => 0,
		);

		if ( ! ( $post instanceof \WP_Post ) ) {
			return $config;
		}

		if ( function_exists( 'parse_blocks' ) ) {
			$blocks = parse_blocks( $post->post_content );
			if ( is_array( $blocks ) ) {
				$found = $this->find_blog_block_config( $blocks );
				if ( $found['is_blog'] ) {
					return $found;
				}
			}
		}

		$template = get_page_template_slug( $post->ID );
		if ( 'page-blog.php' === $template || 'blog' === $post->post_name ) {
			$config['is_blog'] = true;
		}

		return $config;
	}

	/**
	 * Find blog block config recursively.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return array
	 */
	private function find_blog_block_config( array $blocks ) {
		$config = array(
			'is_blog'          => false,
			'per_page'         => 16,
			'fixed_category_id' => 0,
		);

		$max_blocks = 5000;
		$count      = 0;

		foreach ( $blocks as $block ) {
			if ( $count >= $max_blocks ) {
				break;
			}
			$count++;

			if ( ! is_array( $block ) ) {
				continue;
			}

			$name = isset( $block['blockName'] ) ? $block['blockName'] : '';

			if ( 'ct-custom/blog-filter' === $name || 'ct-custom/blog-category' === $name ) {
				$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
				$per_page = isset( $attrs['itemsPerPage'] ) ? absint( $attrs['itemsPerPage'] ) : 16;
				if ( $per_page < 1 ) {
					$per_page = 16;
				}

				$fixed_category_id = 0;
				if ( 'ct-custom/blog-category' === $name ) {
					$fixed_category_id = isset( $attrs['fixedCategoryId'] ) ? absint( $attrs['fixedCategoryId'] ) : 0;
				}

				return array(
					'is_blog'          => true,
					'per_page'         => $per_page,
					'fixed_category_id' => $fixed_category_id,
				);
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$found = $this->find_blog_block_config( $block['innerBlocks'] );
				if ( $found['is_blog'] ) {
					return $found;
				}
			}
		}

		return $config;
	}

	/**
	 * Build ItemList schema for blog listings.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $page_url Page URL.
	 * @param array  $config Blog config.
	 * @return array
	 */
	private function build_blog_item_list_schema( $post_id, $page_url, array $config ) {
		if ( ! function_exists( 'bs_blog_get_posts_query' ) ) {
			return array();
		}

		if ( function_exists( 'bs_blog_enabled' ) && ! bs_blog_enabled() ) {
			return array();
		}

		$per_page = isset( $config['per_page'] ) ? absint( $config['per_page'] ) : 16;
		if ( $per_page < 1 ) {
			$per_page = 16;
		}

		$fixed_category_id = isset( $config['fixed_category_id'] ) ? absint( $config['fixed_category_id'] ) : 0;
		$lang = function_exists( 'bs_blog_get_current_language_iso2' ) ? bs_blog_get_current_language_iso2() : '';
		$page = $this->get_current_paged();

		$query = bs_blog_get_posts_query( $lang, $fixed_category_id, array(), array(), $per_page, $page );
		if ( ! ( $query instanceof \WP_Query ) ) {
			return array();
		}

		$items     = array();
		$position  = 0;
		$max_items = 200;

		while ( $query->have_posts() ) {
			$query->the_post();
			$position++;
			if ( $position > $max_items ) {
				break;
			}

			$item_url = get_permalink();
			$title    = get_the_title();

			$list_item = array(
				'@type'    => 'ListItem',
				'@id'      => $page_url . '#listitem-' . $position,
				'position' => $position,
			);

			if ( '' !== $item_url ) {
				$list_item['url']  = $item_url;
				$list_item['item'] = array( '@id' => $item_url );
			}

			if ( '' !== $title ) {
				$list_item['name'] = $title;
			}

			$items[] = $list_item;
		}

		wp_reset_postdata();

		if ( empty( $items ) ) {
			return array();
		}

		return array(
			'@type'           => 'ItemList',
			'@id'             => $page_url . '#itemlist',
			'itemListOrder'   => 'https://schema.org/ItemListOrderDescending',
			'numberOfItems'   => count( $items ),
			'itemListElement' => $items,
		);
	}

	/**
	 * Build sameAs array from social networks option.
	 *
	 * @return array List of social profile URLs.
	 */
	private function build_schema_same_as() {
		$networks_raw = get_option( 'bs_custom_social_networks', '[]' );
		$networks     = json_decode( stripslashes( $networks_raw ), true );

		if ( ! is_array( $networks ) ) {
			return array();
		}

		$same_as   = array();
		$max_items = 50;
		$count     = 0;

		foreach ( $networks as $network ) {
			if ( $count >= $max_items ) {
				break;
			}
			$count++;

			if ( ! empty( $network['url'] ) ) {
				$same_as[] = $network['url'];
			}
		}

		/* Also include global social profiles setting */
		$profiles = get_option( 'bs_seo_global_social_profiles', '' );
		if ( '' !== $profiles ) {
			$urls = explode( "\n", $profiles );
			$url_count = 0;

			foreach ( $urls as $url ) {
				if ( $url_count >= 20 ) {
					break;
				}
				$url_count++;

				$trimmed = trim( $url );
				if ( '' !== $trimmed && ! in_array( $trimmed, $same_as, true ) ) {
					$same_as[] = $trimmed;
				}
			}
		}

		return $same_as;
	}
}
