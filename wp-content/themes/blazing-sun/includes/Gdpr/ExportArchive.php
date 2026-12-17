<?php
/**
 * ExportArchive — a person's data as a ZIP with data.json (machine-readable,
 * Art. 20) and data.html (human-readable, Art. 15), spec §4.3.
 *
 * @package BlazingSun\Gdpr
 */

declare(strict_types=1);

namespace BlazingSun\Gdpr;

final class ExportArchive {

	public const SCHEMA = 'gdpr-export/1';

	/**
	 * @param array<int,array{key?:string,label:string,items:array<int,array<int,array{name:string,value:string}>>}> $groups From PersonalData::export_all().
	 * @return array<string,mixed>
	 */
	public static function document( int $user_id, string $email, array $groups ): array {
		$out = array();
		foreach ( $groups as $group ) {
			$items = array();
			foreach ( $group['items'] as $item ) {
				$items[] = array_column( $item, 'value', 'name' );
			}
			$out[] = array(
				'key'   => (string) ( $group['key'] ?? '' ),
				'label' => $group['label'],
				'items' => $items,
			);
		}

		return array(
			'schema'      => self::SCHEMA,
			'exported_at' => gmdate( 'c' ),
			'subject'     => array(
				'id'    => $user_id,
				'email' => $email,
			),
			'groups'      => $out,
		);
	}

	/**
	 * @param array<string,mixed> $document From document().
	 */
	public static function html( array $document ): string {
		$site = (string) get_bloginfo( 'name' );
		$html = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . esc_html( $site ) . '</title>'
			. '<style>body{font:15px/1.5 system-ui,sans-serif;max-width:900px;margin:2rem auto;padding:0 1rem;color:#222}'
			. 'table{border-collapse:collapse;width:100%;margin:0 0 1rem}th,td{border:1px solid #ccc;padding:.4rem;text-align:left;vertical-align:top}th{width:30%;background:#f4f4f4}</style></head><body>';
		/* translators: %s: site name */
		$html .= '<h1>' . esc_html( sprintf( __( 'Your data at %s', 'blazing-sun' ), $site ) ) . '</h1>';
		$html .= '<p>' . esc_html( (string) $document['subject']['email'] . ' — ' . (string) $document['exported_at'] ) . '</p>';
		foreach ( $document['groups'] as $group ) {
			$html .= '<h2>' . esc_html( (string) $group['label'] ) . '</h2>';
			foreach ( $group['items'] as $item ) {
				$html .= '<table>';
				foreach ( $item as $name => $value ) {
					$html .= '<tr><th>' . esc_html( (string) $name ) . '</th><td>' . esc_html( is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value ) ) . '</td></tr>';
				}
				$html .= '</table>';
			}
		}

		return $html . '</body></html>';
	}

	/**
	 * The machine-readable file. Invalid UTF-8 (from another plugin's
	 * exporter) becomes U+FFFD instead of emptying the whole file.
	 *
	 * @param array<string,mixed> $document From document().
	 * @throws \RuntimeException When the document cannot be encoded.
	 */
	public static function json( array $document ): string {
		$json = wp_json_encode( $document, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE );
		if ( ! is_string( $json ) ) {
			throw new \RuntimeException( 'Blazing Sun GDPR: export JSON could not be encoded (' . esc_html( json_last_error_msg() ) . ').' );
		}

		return $json;
	}

	/**
	 * @param array<string,mixed> $document From document().
	 * @throws \RuntimeException When the document cannot be encoded.
	 */
	public static function zip( array $document ): string {
		return ZipWriter::build(
			array(
				'data.json' => self::json( $document ),
				'data.html' => self::html( $document ),
			)
		);
	}
}
