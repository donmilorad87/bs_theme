<?php
/**
 * PHPUnit bootstrap: autoloader, an in-memory stand-in for wpdb and the few WordPress functions the tested classes call.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

// phpcs:disable -- test doubles for WordPress classes and functions.

if ( ! class_exists( 'wpdb' ) ) {
	class wpdb {
		public string $prefix     = 'wp_';
		public int $insert_id     = 0;
		public string $last_error = '';
		/** @var array<int,array{0:string,1:mixed}> every call: method, arguments */
		public array $calls = array();
		/** @var array<int,mixed> results handed out, in order, by get_row / get_results / get_var */
		public array $results = array();

		public function get_charset_collate(): string {
			return 'DEFAULT CHARSET=utf8mb4';
		}

		public function prepare( string $sql, ...$args ): string {
			return $sql . ' | ' . wp_json_encode( $args );
		}

		public function insert( string $table, array $data, $format = null ) {
			$this->calls[]   = array( 'insert', array( $table, $data ) );
			$this->insert_id = 7;
			return 1;
		}

		public function update( string $table, array $data, array $where, $format = null, $where_format = null ) {
			$this->calls[] = array( 'update', array( $table, $data, $where ) );
			return 1;
		}

		public function delete( string $table, array $where, $format = null ) {
			$this->calls[] = array( 'delete', array( $table, $where ) );
			return 1;
		}

		public function query( string $sql ) {
			$this->calls[] = array( 'query', $sql );
			return 1;
		}

		public function get_row( string $sql, $output = 'ARRAY_A' ) {
			$this->calls[] = array( 'get_row', $sql );
			return array_shift( $this->results );
		}

		public function get_results( string $sql, $output = 'ARRAY_A' ) {
			$this->calls[] = array( 'get_results', $sql );
			return array_shift( $this->results ) ?? array();
		}

		public function get_var( string $sql ) {
			$this->calls[] = array( 'get_var', $sql );
			return array_shift( $this->results );
		}

		public function esc_like( string $text ): string {
			return addcslashes( $text, '_%\\' );
		}
	}
}

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $text ): string {
		return trim( strip_tags( (string) $text ) );
	}
}

function wp_json_encode( $data ) {
	return json_encode( $data );
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( (string) $url, $component );
	}
}

function sanitize_text_field( $text ): string {
	return trim( (string) preg_replace( '/\s+/', ' ', strip_tags( (string) $text ) ) );
}

if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	function sanitize_textarea_field( $text ): string {
		return trim( strip_tags( (string) $text ) );
	}
}

if ( ! function_exists( 'is_serialized' ) ) {
	function is_serialized( $data ): bool {
		return is_string( $data ) && 1 === preg_match( '/^(?:N;|[aOsibd]:[0-9:])/', trim( $data ) );
	}
}

function wp_kses_post( $html ): string {
	return (string) preg_replace( '#<script.*?</script>#s', '', (string) $html );
}

function esc_html( $text ): string {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

if ( ! function_exists( 'get_bloginfo' ) ) {
	function get_bloginfo( string $show = '' ): string {
		return 'name' === $show ? 'Test Site' : '';
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ): string {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

function current_time( string $type ): string {
	return '2026-12-08 10:00:00';
}

function __( string $text, string $domain = 'default' ): string {
	return $text;
}

// Catalog: category address from its name, attachment details from the media library ($GLOBALS['bs_store_test_attachments'][id] = mime, filesize).
if ( ! function_exists( 'absint' ) ) {
	function absint( $value ): int {
		return abs( (int) $value );
	}
}
if ( ! function_exists( 'sanitize_title' ) ) {
	function sanitize_title( $title ): string {
		return trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $title ) ), '-' );
	}
}
if ( ! function_exists( 'get_post_mime_type' ) ) {
	function get_post_mime_type( $post = null ) {
		return $GLOBALS['bs_store_test_attachments'][ (int) $post ]['mime'] ?? false;
	}
}
if ( ! function_exists( 'wp_get_attachment_metadata' ) ) {
	function wp_get_attachment_metadata( $attachment_id = 0 ) {
		$file = $GLOBALS['bs_store_test_attachments'][ (int) $attachment_id ] ?? null;
		return null === $file ? false : ( $file['meta'] ?? array( 'filesize' => $file['filesize'] ) );
	}
}
if ( ! function_exists( 'get_attached_file' ) ) {
	function get_attached_file( $attachment_id ) {
		return $GLOBALS['bs_store_test_attachments'][ (int) $attachment_id ]['path'] ?? false;
	}
}
if ( ! function_exists( 'wp_get_upload_dir' ) ) {
	function wp_get_upload_dir(): array {
		return array( 'baseurl' => 'https://shop.test/wp-content/uploads', 'basedir' => sys_get_temp_dir() );
	}
}
if ( ! function_exists( 'wp_get_registered_image_subsizes' ) ) {
	function wp_get_registered_image_subsizes(): array {
		return array( 'thumbnail' => array( 'width' => 150, 'height' => 150, 'crop' => true ) );
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ): string {
		return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
}

if ( ! function_exists( 'is_email' ) ) {
	function is_email( $email ) {
		return false === filter_var( $email, FILTER_VALIDATE_EMAIL ) ? false : $email;
	}
}

if ( ! function_exists( 'sanitize_email' ) ) {
	function sanitize_email( $email ): string {
		return false === filter_var( $email, FILTER_VALIDATE_EMAIL ) ? '' : (string) $email;
	}
}

if ( ! function_exists( 'get_pages' ) ) {
	function get_pages( $args = array() ) {
		return array( (object) array( 'ID' => 3, 'post_title' => 'Terms' ) );
	}
}

if ( ! function_exists( 'get_current_user_id' ) ) {
	function get_current_user_id(): int {
		return (int) ( $GLOBALS['bs_store_test_user'] ?? 0 );
	}
}

if ( ! function_exists( 'wp_mail' ) ) {
	/** Records every mail in $GLOBALS['bs_store_test_mails'] as [to, subject, message]. */
	function wp_mail( $to, $subject, $message ): bool {
		$GLOBALS['bs_store_test_mails'][] = array( $to, $subject, $message );
		return true;
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( string $name, $fallback = false ) {
		return 'admin_email' === $name ? 'admin@example.com' : $fallback;
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	/**
	 * Runs the callbacks a test put in $GLOBALS['bs_test_filters'][ $tag ].
	 */
	function apply_filters( string $tag, $value, ...$args ) {
		foreach ( $GLOBALS['bs_test_filters'][ $tag ] ?? array() as $callback ) {
			$value = $callback( $value, ...$args );
		}
		return $value;
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	// Admin UI helpers: enough of esc_url() to see that an address is attribute-escaped.
	function esc_url( $url ): string {
		return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'do_action' ) ) {
	/**
	 * Records every action in $GLOBALS['bs_test_actions'] as [tag, args] and runs the callbacks a test put in
	 * $GLOBALS['bs_test_filters'][ $tag ].
	 */
	function do_action( string $tag, ...$args ): void {
		$GLOBALS['bs_test_actions'][] = array( $tag, $args );
		foreach ( $GLOBALS['bs_test_filters'][ $tag ] ?? array() as $callback ) {
			$callback( ...$args );
		}
	}
}

if ( ! function_exists( 'get_user_by' ) ) {
	function get_user_by( $field, $value ) {
		return false;
	}
}

if ( ! function_exists( 'wp_kses_allowed_html' ) ) {
	function wp_kses_allowed_html( $context = '' ): array {
		return array(
			'p' => array(),
			'a' => array( 'href' => true ),
		);
	}
}
if ( ! function_exists( '_n' ) ) {
	function _n( string $single, string $plural, int $number, string $domain = 'default' ): string {
		return 1 === $number ? $single : $plural;
	}
}

require_once dirname( __DIR__, 2 ) . '/autoload.php';
