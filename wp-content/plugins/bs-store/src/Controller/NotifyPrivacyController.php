<?php
/**
 * WordPress personal-data export and erase (Tools → Export / Erase Personal Data) for the notification data: the
 * message log, consent answers and push subscriptions of the customers with that email address.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Controller;

use BlazingSun\Store\Notify\ConsentStore;
use BlazingSun\Store\Notify\LogRepository;
use BlazingSun\Store\Notify\PushSubscriptions;
use wpdb;

/**
 * The store had no exporter / eraser of its own; this one covers only the notification tables.
 */
final class NotifyPrivacyController {

	/**
	 * Constructor.
	 *
	 * @param wpdb $db WordPress database object.
	 */
	public function __construct( private readonly wpdb $db ) {}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'erasers' ) );
	}

	/**
	 * Filter wp_privacy_personal_data_exporters.
	 *
	 * @param mixed $exporters Exporters.
	 * @return array<string,array{exporter_friendly_name:string,callback:callable}>
	 */
	public function exporters( $exporters ): array {
		$exporters                    = is_array( $exporters ) ? $exporters : array();
		$exporters['bs-store-notify'] = array(
			'exporter_friendly_name' => __( 'Store messages and notification consent', 'bs-store' ),
			'callback'               => array( $this, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Filter wp_privacy_personal_data_erasers.
	 *
	 * @param mixed $erasers Erasers.
	 * @return array<string,array{eraser_friendly_name:string,callback:callable}>
	 */
	public function erasers( $erasers ): array {
		$erasers                    = is_array( $erasers ) ? $erasers : array();
		$erasers['bs-store-notify'] = array(
			'eraser_friendly_name' => __( 'Store messages and notification consent', 'bs-store' ),
			'callback'             => array( $this, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Exports the data of an email address.
	 *
	 * @param string $email Email address.
	 * @return array{data:array<int,array<string,mixed>>,done:bool}
	 */
	public function export( string $email ): array {
		$items = array();
		$log   = new LogRepository( $this->db );
		$subs  = new PushSubscriptions( $this->db );
		foreach ( $this->customers( $email ) as $id_customer ) {
			foreach ( $log->of_customer( $id_customer ) as $row ) {
				$items[] = self::item(
					'bs-store-messages',
					__( 'Messages from the store', 'bs-store' ),
					'msg-' . $row['id'],
					array(
						__( 'Date', 'bs-store' )    => $row['date_add'],
						__( 'Channel', 'bs-store' ) => $row['channel'],
						__( 'Sent to', 'bs-store' ) => $row['recipient'],
						__( 'Message', 'bs-store' ) => $row['template'],
						__( 'Status', 'bs-store' )  => $row['status'],
					)
				);
			}
			foreach ( $subs->export( $id_customer ) as $i => $row ) {
				$items[] = self::item(
					'bs-store-push',
					__( 'Notification subscriptions', 'bs-store' ),
					'push-' . $id_customer . '-' . $i,
					array(
						__( 'Date', 'bs-store' )   => $row['date_add'],
						__( 'Type', 'bs-store' )   => $row['type'],
						__( 'Device', 'bs-store' ) => $row['user_agent'],
						__( 'Active', 'bs-store' ) => $row['active'],
					)
				);
			}
		}
		foreach ( ( new ConsentStore( $this->db ) )->history( array( $email ), $this->customers( $email )[0] ?? 0 ) as $row ) {
			$items[] = self::item(
				'bs-store-consent',
				__( 'Notification consent', 'bs-store' ),
				'consent-' . $row['id_notification_consent'],
				array(
					__( 'Date', 'bs-store' )    => $row['date_add'],
					__( 'Channel', 'bs-store' ) => $row['kind'],
					__( 'Address', 'bs-store' ) => $row['contact'],
					__( 'Answer', 'bs-store' )  => '1' === (string) $row['granted'] ? __( 'Yes', 'bs-store' ) : __( 'No', 'bs-store' ),
					__( 'Where', 'bs-store' )   => $row['source'],
				)
			);
		}

		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * Erases the data of an email address. "No" answers are kept with the address hashed, so no message is sent again.
	 *
	 * @param string $email Email address.
	 * @return array{items_removed:int,items_retained:int,messages:string[],done:bool}
	 */
	public function erase( string $email ): array {
		$removed = 0;
		$log     = new LogRepository( $this->db );
		$subs    = new PushSubscriptions( $this->db );
		$ids     = $this->customers( $email );
		foreach ( $ids as $id_customer ) {
			$removed += $log->erase_customer( $id_customer ) + $subs->remove_all( $id_customer );
		}
		$removed += ( new ConsentStore( $this->db ) )->erase( array( $email ), $ids[0] ?? 0 );

		return array(
			'items_removed'  => $removed,
			'items_retained' => 0,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Store customers with this email address.
	 *
	 * @param string $email Email address.
	 * @return int[]
	 */
	private function customers( string $email ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$ids = $this->db->get_col( $this->db->prepare( 'SELECT id_customer FROM %i WHERE email = %s LIMIT 20', $this->db->prefix . 'bs_store_customer', $email ) );

		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * One export item.
	 *
	 * @param string               $group Group id.
	 * @param string               $label Group label.
	 * @param string               $id    Item id.
	 * @param array<string,mixed>  $data  Name => value.
	 * @return array<string,mixed>
	 */
	private static function item( string $group, string $label, string $id, array $data ): array {
		$pairs = array();
		foreach ( $data as $name => $value ) {
			$pairs[] = array(
				'name'  => (string) $name,
				'value' => (string) $value,
			);
		}

		return array(
			'group_id'    => $group,
			'group_label' => $label,
			'item_id'     => $id,
			'data'        => $pairs,
		);
	}
}
