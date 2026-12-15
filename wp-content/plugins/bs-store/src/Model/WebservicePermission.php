<?php
/**
 * Model of the bs_store_webservice_permission table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One allowed HTTP method on one resource for one webservice key.
 */
final class WebservicePermission extends ObjectModel {

	public const METHODS = array( 'GET', 'POST', 'PUT', 'DELETE' );

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'webservice_permission',
			'primary' => 'id_webservice_permission',
			'fields'  => array(
				'id_webservice_account' => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'resource'              => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 50,
				),
				'method'                => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 6,
				),
			),
		);
	}

	/**
	 * Permissions of a key.
	 *
	 * @param int $account_id Webservice account id.
	 * @return array<string,string[]> Resource => allowed methods.
	 */
	public static function grid( int $account_id ): array {
		$grid = array();
		$page = self::paginate(
			array(
				'where'    => array( 'id_webservice_account' => $account_id ),
				// Resources × 4 methods; far below this.
				'per_page' => 5000,
			)
		);
		foreach ( $page['rows'] as $row ) {
			$grid[ (string) $row->get( 'resource' ) ][] = (string) $row->get( 'method' );
		}

		return $grid;
	}

	/**
	 * Replaces the permissions of a key.
	 *
	 * @param int                    $account_id Webservice account id.
	 * @param array<string,string[]> $grid       Resource => allowed methods; the caller keeps it to known resources and METHODS.
	 */
	public static function replace( int $account_id, array $grid ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$done = false !== $wpdb->delete( self::table(), array( 'id_webservice_account' => $account_id ), array( '%d' ) );
		foreach ( $grid as $resource => $methods ) {
			foreach ( $methods as $method ) {
				$row  = new self(
					array(
						'id_webservice_account' => $account_id,
						'resource'              => $resource,
						'method'                => $method,
					)
				);
				$done = $row->save() && $done;
			}
		}

		return $done;
	}
}
