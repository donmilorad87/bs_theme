<?php
/**
 * "Regenerate thumbnails" in small steps, and the "Check images" report.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Images;

use wpdb;

/**
 * A run is a state array the caller keeps (an option): which entities, where it stopped, how many are done, the
 * errors. step() works for a few seconds and returns the new state, so a shared host's time limit is never reached
 * and a run interrupted halfway goes on from where it stopped.
 */
final class Regeneration {

	/** Entity => [table without prefix, entity id column, attachment column, edit screen slug]. */
	public const SOURCES = array(
		'products'      => array( 'image', 'id_product', 'id_attachment', 'bs-store-products' ),
		'categories'    => array( 'category', 'id_category', 'id_image', 'bs-store-category' ),
		'manufacturers' => array( 'manufacturer', 'id_manufacturer', 'id_image', 'bs-store-manufacturers' ),
		'suppliers'     => array( 'supplier', 'id_supplier', 'id_image', 'bs-store-suppliers' ),
		'stores'        => array( 'store', 'id_store', 'id_image', 'bs-store-stores' ),
	);

	/** Most errors a run keeps. */
	private const MAX_ERRORS = 50;

	/** Images read per query. */
	private const BATCH = 20;

	/**
	 * Constructor.
	 *
	 * @param wpdb           $db        Database.
	 * @param ImageGenerator $generator Image maker.
	 */
	public function __construct( private readonly wpdb $db, private readonly ImageGenerator $generator ) {}

	/**
	 * A new run.
	 *
	 * @param string $entity  One of SOURCES or "all".
	 * @param int    $type_id One image type, 0 for all.
	 * @param bool   $erase   Delete the store files first.
	 * @return array<string,mixed>
	 */
	public function start( string $entity, int $type_id, bool $erase ): array {
		$entities = 'all' === $entity ? array_keys( self::SOURCES ) : array_values( array_intersect( array( $entity ), array_keys( self::SOURCES ) ) );
		$total    = 0;
		foreach ( $entities as $name ) {
			$total += $this->count( $name );
		}

		return array(
			'entities' => $entities,
			'index'    => 0,
			'offset'   => 0,
			'type'     => max( 0, $type_id ),
			'erase'    => $erase,
			'done'     => 0,
			'total'    => $total,
			'errors'   => array(),
			'finished' => array() === $entities,
		);
	}

	/**
	 * Works on the run for up to $seconds and returns its new state.
	 *
	 * @param array<string,mixed> $state   Run.
	 * @param float               $seconds Time budget.
	 * @return array<string,mixed>
	 */
	public function step( array $state, float $seconds ): array {
		$until = microtime( true ) + $seconds;
		// At least one batch (so a run always moves on), at most 50 per request whatever the clock says.
		for ( $round = 0; $round < 50; $round++ ) {
			if ( ! empty( $state['finished'] ) || ( $round > 0 && microtime( true ) >= $until ) ) {
				break;
			}
			$entity = (string) ( $state['entities'][ $state['index'] ] ?? '' );
			$rows   = '' === $entity ? array() : $this->rows( $entity, (int) $state['offset'], self::BATCH );
			if ( array() === $rows ) {
				++$state['index'];
				$state['offset']   = 0;
				$state['finished'] = $state['index'] >= count( $state['entities'] );
				continue;
			}
			foreach ( $rows as $row ) {
				$error = $this->generator->ensure( $row['attachment'], $entity, (int) $state['type'], ! empty( $state['erase'] ) );
				if ( '' !== $error && count( $state['errors'] ) < self::MAX_ERRORS ) {
					$state['errors'][] = array( $entity, $row['id'], $row['attachment'], $error );
				}
				++$state['done'];
			}
			$state['offset'] += count( $rows );
		}

		return $state;
	}

	/**
	 * Problems of the images the store uses: deleted from the media library, file missing on disk, store sizes not
	 * made yet, or a format the server cannot resize.
	 *
	 * @param int $limit Most problems listed.
	 * @return array<int,array{entity:string,id:int,attachment:int,problem:string,file:string,edit:string}>
	 */
	public function check( int $limit ): array {
		$sizes    = $this->generator->sizes();
		$problems = array();
		foreach ( self::SOURCES as $entity => $source ) {
			$needed = $sizes->for_entity( $entity );
			// Bounded scan: 100 batches of 20 = 2,000 images per entity.
			for ( $page = 0; $page < 100; $page++ ) {
				$rows = $this->rows( $entity, $page * self::BATCH, self::BATCH );
				foreach ( $rows as $row ) {
					$problem = $this->problem( $row['attachment'], $needed );
					if ( '' !== $problem && count( $problems ) < $limit ) {
						$problems[] = array(
							'entity'     => $entity,
							'id'         => $row['id'],
							'attachment' => $row['attachment'],
							'problem'    => $problem,
							'file'       => (string) get_post_meta( $row['attachment'], '_wp_attached_file', true ),
							'edit'       => $source[3],
						);
					}
				}
				if ( count( $rows ) < self::BATCH || count( $problems ) >= $limit ) {
					break;
				}
			}
		}

		return $problems;
	}

	/**
	 * Number of images of an entity.
	 *
	 * @param string $entity Entity.
	 */
	public function count( string $entity ): int {
		[ $table, , $column ] = self::SOURCES[ $entity ];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, admin tool.
		return (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i WHERE %i > 0', $this->db->prefix . 'bs_store_' . $table, $column ) );
	}

	/**
	 * Problem code of one image: deleted | missing | format | sizes, '' when fine.
	 *
	 * @param int               $id     Attachment id.
	 * @param array<int,string> $needed Store sizes it should have.
	 */
	private function problem( int $id, array $needed ): string {
		if ( 'attachment' !== get_post_type( $id ) ) {
			return 'deleted';
		}
		$file = get_attached_file( $id );
		if ( ! is_string( $file ) || ! file_exists( $file ) ) {
			return 'missing';
		}
		if ( ! wp_image_editor_supports( array( 'mime_type' => (string) get_post_mime_type( $id ) ) ) ) {
			return 'format';
		}
		$meta = wp_get_attachment_metadata( $id );
		$meta = is_array( $meta ) ? $meta : array();
		$have = is_array( $meta['sizes'] ?? null ) ? array_keys( $meta['sizes'] ) : array();
		$all  = $this->generator->sizes()->wp_sizes();
		foreach ( array_diff( $needed, $have ) as $name ) {
			$width  = (int) ( $meta['width'] ?? 0 );
			$height = (int) ( $meta['height'] ?? 0 );
			// A box the original already fits in needs no file of its own: the original is shown.
			if ( ImageMarkup::fit( $width, $height, array( $all[ $name ][0], $all[ $name ][1] ) ) !== array( $width, $height ) ) {
				return 'sizes';
			}
		}

		return '';
	}

	/**
	 * A batch of an entity's images: entity id and attachment id.
	 *
	 * @param string $entity Entity.
	 * @param int    $offset Rows to skip.
	 * @param int    $limit  Rows to read.
	 * @return array<int,array{id:int,attachment:int}>
	 */
	private function rows( string $entity, int $offset, int $limit ): array {
		[ $table, $primary, $column ] = self::SOURCES[ $entity ];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, admin tool, read in batches.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT %i AS id, %i AS attachment FROM %i WHERE %i > 0 ORDER BY %i, %i LIMIT %d, %d', $primary, $column, $this->db->prefix . 'bs_store_' . $table, $column, $primary, $column, $offset, $limit ), ARRAY_A );

		return array_map(
			static fn( array $row ): array => array(
				'id'         => (int) $row['id'],
				'attachment' => (int) $row['attachment'],
			),
			is_array( $rows ) ? $rows : array()
		);
	}
}
