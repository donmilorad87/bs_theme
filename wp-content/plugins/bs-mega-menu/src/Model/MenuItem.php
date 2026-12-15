<?php
/**
 * One row of the bs_mega_menu_items table.
 *
 * @package BlazingSun\MegaMenu
 */

declare(strict_types=1);

namespace BlazingSun\MegaMenu\Model;

use InvalidArgumentException;

/**
 * A menu item. All SQL for the table lives here; services work with this object only.
 */
final class MenuItem {

	public const TABLE = 'bs_mega_menu_items';

	/**
	 * Primary key, 0 until the row is saved.
	 *
	 * @var int
	 */
	private int $id = 0;

	/**
	 * Parent item id, null for a top-level category.
	 *
	 * @var int|null
	 */
	private ?int $parent_id = null;

	/**
	 * One of the NodeType constants.
	 *
	 * @var string
	 */
	private string $node_type = NodeType::LINK;

	/**
	 * Text shown in the menu.
	 *
	 * @var string
	 */
	private string $label = '';

	/**
	 * Link target: a site-relative path or an absolute http(s) URL; '' for none.
	 *
	 * @var string
	 */
	private string $url = '';

	/**
	 * Icon name (categories only), '' for none.
	 *
	 * @var string
	 */
	private string $icon_key = '';

	/**
	 * Small label next to the item ("New"), '' for none.
	 *
	 * @var string
	 */
	private string $badge_text = '';

	/**
	 * Text of the "view all" link under a category's panel, '' for none.
	 *
	 * @var string
	 */
	private string $view_all_text = '';

	/**
	 * Position among its siblings, starting at 0.
	 *
	 * @var int
	 */
	private int $sort_order = 0;

	/**
	 * Creation time (UTC, MySQL datetime).
	 *
	 * @var string
	 */
	private string $created_at = '';

	/**
	 * Last change (UTC, MySQL datetime).
	 *
	 * @var string
	 */
	private string $updated_at = '';

	/**
	 * Primary key.
	 */
	public function get_id(): int {
		return $this->id;
	}

	/**
	 * Sets the primary key.
	 *
	 * @param int $id Row id.
	 */
	public function set_id( int $id ): void {
		$this->id = max( 0, $id );
	}

	/**
	 * Parent item id, null for a top-level category.
	 */
	public function get_parent_id(): ?int {
		return $this->parent_id;
	}

	/**
	 * Sets the parent.
	 *
	 * @param int|null $parent_id Parent id; null or 0 means top level.
	 */
	public function set_parent_id( ?int $parent_id ): void {
		$this->parent_id = null !== $parent_id && $parent_id > 0 ? $parent_id : null;
	}

	/**
	 * Item type.
	 */
	public function get_node_type(): string {
		return $this->node_type;
	}

	/**
	 * Sets the item type.
	 *
	 * @param string $node_type One of the NodeType constants.
	 * @throws InvalidArgumentException For an unknown type.
	 */
	public function set_node_type( string $node_type ): void {
		if ( ! NodeType::is_valid( $node_type ) ) {
			throw new InvalidArgumentException( 'Unknown menu item type.' );
		}
		$this->node_type = $node_type;
	}

	/**
	 * Text shown in the menu.
	 */
	public function get_label(): string {
		return $this->label;
	}

	/**
	 * Sets the label.
	 *
	 * @param string $label Label.
	 */
	public function set_label( string $label ): void {
		$this->label = mb_substr( $label, 0, 255 );
	}

	/**
	 * Link target.
	 */
	public function get_url(): string {
		return $this->url;
	}

	/**
	 * Sets the link target.
	 *
	 * @param string $url Site-relative path or absolute URL, already sanitised.
	 */
	public function set_url( string $url ): void {
		$this->url = mb_substr( $url, 0, 500 );
	}

	/**
	 * Icon name.
	 */
	public function get_icon_key(): string {
		return $this->icon_key;
	}

	/**
	 * Sets the icon name.
	 *
	 * @param string $icon_key Icon name, '' for none.
	 */
	public function set_icon_key( string $icon_key ): void {
		$this->icon_key = mb_substr( $icon_key, 0, 50 );
	}

	/**
	 * Badge text.
	 */
	public function get_badge_text(): string {
		return $this->badge_text;
	}

	/**
	 * Sets the badge text.
	 *
	 * @param string $badge_text Badge, '' for none.
	 */
	public function set_badge_text( string $badge_text ): void {
		$this->badge_text = mb_substr( $badge_text, 0, 100 );
	}

	/**
	 * "View all" link text.
	 */
	public function get_view_all_text(): string {
		return $this->view_all_text;
	}

	/**
	 * Sets the "view all" link text.
	 *
	 * @param string $view_all_text Text, '' for none.
	 */
	public function set_view_all_text( string $view_all_text ): void {
		$this->view_all_text = mb_substr( $view_all_text, 0, 255 );
	}

	/**
	 * Position among siblings.
	 */
	public function get_sort_order(): int {
		return $this->sort_order;
	}

	/**
	 * Sets the position among siblings.
	 *
	 * @param int $sort_order Position, starting at 0.
	 */
	public function set_sort_order( int $sort_order ): void {
		$this->sort_order = max( 0, $sort_order );
	}

	/**
	 * Creation time (UTC).
	 */
	public function get_created_at(): string {
		return $this->created_at;
	}

	/**
	 * Sets the creation time.
	 *
	 * @param string $created_at UTC MySQL datetime.
	 */
	public function set_created_at( string $created_at ): void {
		$this->created_at = $created_at;
	}

	/**
	 * Last change (UTC).
	 */
	public function get_updated_at(): string {
		return $this->updated_at;
	}

	/**
	 * Sets the last-change time.
	 *
	 * @param string $updated_at UTC MySQL datetime.
	 */
	public function set_updated_at( string $updated_at ): void {
		$this->updated_at = $updated_at;
	}

	/**
	 * Builds the object from a database row.
	 *
	 * @param array<string,mixed> $row Row as an associative array.
	 */
	public static function from_row( array $row ): self {
		$item = new self();
		$item->set_id( (int) ( $row['id'] ?? 0 ) );
		$item->set_parent_id( isset( $row['parent_id'] ) ? (int) $row['parent_id'] : null );
		$item->set_node_type( (string) ( $row['node_type'] ?? NodeType::LINK ) );
		$item->set_label( (string) ( $row['label'] ?? '' ) );
		$item->set_url( (string) ( $row['url'] ?? '' ) );
		$item->set_icon_key( (string) ( $row['icon_key'] ?? '' ) );
		$item->set_badge_text( (string) ( $row['badge_text'] ?? '' ) );
		$item->set_view_all_text( (string) ( $row['view_all_text'] ?? '' ) );
		$item->set_sort_order( (int) ( $row['sort_order'] ?? 0 ) );
		$item->set_created_at( (string) ( $row['created_at'] ?? '' ) );
		$item->set_updated_at( (string) ( $row['updated_at'] ?? '' ) );

		return $item;
	}

	/**
	 * Every item, parents before their children, siblings in menu order.
	 *
	 * @return self[]
	 */
	public static function find_all(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- the built tree is cached by MenuService.
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i ORDER BY (parent_id IS NOT NULL), sort_order, id', $wpdb->prefix . self::TABLE ),
			ARRAY_A
		);

		return array_map( array( self::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Inserts or updates the row.
	 *
	 * @return bool False when the database rejected the write.
	 */
	public function save(): bool {
		global $wpdb;

		$now              = gmdate( 'Y-m-d H:i:s' );
		$this->updated_at = $now;
		$table            = $wpdb->prefix . self::TABLE;
		$data             = array(
			'parent_id'     => $this->parent_id,
			'node_type'     => $this->node_type,
			'label'         => $this->label,
			'url'           => $this->url,
			'icon_key'      => $this->icon_key,
			'badge_text'    => $this->badge_text,
			'view_all_text' => $this->view_all_text,
			'sort_order'    => $this->sort_order,
			'updated_at'    => $this->updated_at,
		);
		$formats          = array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s' );

		if ( $this->id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- write.
			return false !== $wpdb->update( $table, $data, array( 'id' => $this->id ), $formats, array( '%d' ) );
		}

		$this->created_at = $now;
		$inserted         = $wpdb->insert( $table, $data + array( 'created_at' => $now ), array_merge( $formats, array( '%s' ) ) );
		if ( false === $inserted ) {
			return false;
		}
		$this->id = (int) $wpdb->insert_id;

		return true;
	}

	/**
	 * Deletes the given rows.
	 *
	 * @param int[] $ids Row ids.
	 * @return bool False when the database rejected the delete.
	 */
	public static function delete_ids( array $ids ): bool {
		global $wpdb;

		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( array() === $ids ) {
			return true;
		}
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the interpolated part is only %d placeholders, one per id.
		return false !== $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ({$placeholders})", array_merge( array( $wpdb->prefix . self::TABLE ), $ids ) ) );
	}

	/**
	 * Starts, commits or rolls back a transaction around a whole-menu save.
	 *
	 * @param string $command START TRANSACTION, COMMIT or ROLLBACK.
	 * @throws InvalidArgumentException For any other command.
	 */
	public static function transaction( string $command ): void {
		global $wpdb;

		if ( ! in_array( $command, array( 'START TRANSACTION', 'COMMIT', 'ROLLBACK' ), true ) ) {
			throw new InvalidArgumentException( 'Unknown transaction command.' );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- one of three fixed strings checked above.
		$wpdb->query( $command );
	}
}
