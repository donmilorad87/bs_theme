<?php
/**
 * Message texts per event: the defaults a feature registers (filter bs_store_notification_templates) and the owner's
 * edits (bs_store_notification_template). render() fills the placeholders, escaped per channel.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Notify;

use wpdb;

/**
 * An event: key => label, group, placeholders (name => description), subject, html, sms, push_title, push_body, event.
 */
final class Templates {

	/** Text fields of a template. */
	public const FIELDS = array( 'subject', 'html', 'sms', 'push_title', 'push_body' );

	/**
	 * Constructor.
	 *
	 * @param wpdb $db WordPress database object.
	 */
	public function __construct( private readonly wpdb $db ) {}

	/**
	 * Registered templates with their defaults.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function events(): array {
		$core = array(
			'test' => array(
				'label'        => __( 'Test message', 'bs-store' ),
				'group'        => __( 'Store', 'bs-store' ),
				'event'        => 'test',
				'placeholders' => array( 'shop' => __( 'Shop name', 'bs-store' ) ),
				'subject'      => __( 'Test message from {shop}', 'bs-store' ),
				'html'         => '<p>' . __( 'This is a test message from {shop}. If you can read it, this channel works.', 'bs-store' ) . '</p>',
				'sms'          => __( 'Test from {shop}: SMS works.', 'bs-store' ),
				'push_title'   => '{shop}',
				'push_body'    => __( 'Test: notifications work.', 'bs-store' ),
			),
		);
		/**
		 * Message templates of store features (BS Abandoned Carts adds its reminders).
		 *
		 * @param array<string,array<string,mixed>> $templates Key => label, group, event, placeholders, subject, html, sms, push_title, push_body.
		 */
		$all = apply_filters( 'bs_store_notification_templates', $core );

		return is_array( $all ) ? array_filter( $all, static fn( $t, $key ): bool => is_array( $t ) && 1 === preg_match( '/^[a-z0-9_]{1,64}$/', (string) $key ), ARRAY_FILTER_USE_BOTH ) : $core;
	}

	/**
	 * A template: the owner's saved texts over the defaults.
	 *
	 * @param string $key Template key.
	 * @return array<string,mixed>|null Null for an unknown key; 'custom' tells whether the owner changed it.
	 */
	public function get( string $key ): ?array {
		$events = self::events();
		if ( ! isset( $events[ $key ] ) ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$row      = $this->db->get_row( $this->db->prepare( 'SELECT subject, html, sms, push_title, push_body FROM %i WHERE template = %s', $this->table(), $key ), ARRAY_A );
		$defaults = array_fill_keys( self::FIELDS, '' );

		return array( 'custom' => is_array( $row ) ) + ( is_array( $row ) ? array_map( 'strval', $row ) : array() ) + array_intersect_key( $events[ $key ], $defaults ) + $defaults + $events[ $key ];
	}

	/**
	 * Saves the owner's texts.
	 *
	 * @param string               $key    Template key.
	 * @param array<string,string> $values Field => text (already sanitised: html through wp_kses_post).
	 */
	public function save( string $key, array $values ): bool {
		if ( ! isset( self::events()[ $key ] ) ) {
			return false;
		}
		$row = array_intersect_key( $values, array_flip( self::FIELDS ) ) + array( 'template' => $key );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$id   = (int) $this->db->get_var( $this->db->prepare( 'SELECT id_notification_template FROM %i WHERE template = %s', $this->table(), $key ) );
		$row += array( 'date_upd' => current_time( 'mysql', true ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom table.
		$done = $id > 0
			? $this->db->update( $this->table(), $row, array( 'id_notification_template' => $id ) )
			: $this->db->insert( $this->table(), $row + array( 'date_add' => $row['date_upd'] ) );
		// phpcs:enable
		if ( false === $done ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a lost edit must leave a trace.
			error_log( '[bs-store] Saving the message template ' . $key . ' failed: ' . $this->db->last_error );
		}

		return false !== $done;
	}

	/**
	 * Back to the default texts.
	 *
	 * @param string $key Template key.
	 */
	public function reset( string $key ): bool {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		return false !== $this->db->delete( $this->table(), array( 'template' => $key ) );
	}

	/**
	 * Fills a template into a message. Pure.
	 *
	 * @param string              $key      Template key.
	 * @param array<string,mixed> $template get() result.
	 * @param array<string,mixed> $values   Placeholder => raw value (cart_url opens the push notification).
	 */
	public static function render( string $key, array $template, array $values ): Message {
		$values = array_map( static fn( $v ): string => is_scalar( $v ) ? (string) $v : '', $values );
		$text   = static fn( string $field ): string => Placeholders::fill( (string) ( $template[ $field ] ?? '' ), $values, Placeholders::TEXT );
		$html   = Placeholders::fill( (string) ( $template['html'] ?? '' ), $values, Placeholders::HTML );

		return new Message(
			$key,
			$text( 'subject' ),
			$html,
			trim( (string) preg_replace( "/\n{3,}/", "\n\n", html_entity_decode( wp_strip_all_tags( (string) preg_replace( '#<(br|/p|/li|/h[1-6])\b[^>]*>#i', "\n", $html ) ), ENT_QUOTES, 'UTF-8' ) ) ),
			$text( 'sms' ),
			$text( 'push_title' ),
			$text( 'push_body' ),
			$values['cart_url'] ?? $values['url'] ?? '',
			$values['icon'] ?? '',
			(string) ( $template['event'] ?? $key ),
			$values
		);
	}

	/**
	 * Table name.
	 */
	private function table(): string {
		return $this->db->prefix . 'bs_store_notification_template';
	}
}
