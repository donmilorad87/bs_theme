<?php
/**
 * PersonalData — what the theme stores about a person, and how to erase it.
 *
 * Plugs into WordPress' own privacy tools (Tools → Export / Erase Personal
 * Data) as one exporter and one eraser. The profile page uses the same
 * registry, so a user sees and deletes exactly what an admin request would.
 *
 * @package BlazingSun\Gdpr
 */

declare(strict_types=1);

namespace BlazingSun\Gdpr;

use BlazingSun\Cpt\ContactMessageCpt;

final class PersonalData {

	private const PER_PAGE      = 50;
	private const MAX_PAGES     = 50;
	private const MAX_CALLBACKS = 30;

	private const MESSAGE_FIELDS = array(
		'_bs_msg_sender_name'  => 'Name',
		'_bs_msg_sender_email' => 'Email',
		'_bs_msg_sender_phone' => 'Phone',
		'_bs_msg_body'         => 'Message',
		'_bs_msg_fields'       => 'Form fields',
		'_bs_msg_attachments'  => 'Attachments',
		'_bs_msg_replies'      => 'Replies',
		'_bs_msg_ip'           => 'IP address',
	);

	public function __construct(
		private readonly ConsentLog $consents,
		private readonly Policies $policies,
		private readonly RequestStore $requests,
	) {}

	/**
	 * @param array<string,array<string,mixed>> $exporters Registered exporters.
	 * @return array<string,array<string,mixed>>
	 */
	public function register_exporter( mixed $exporters ): array {
		$exporters                = is_array( $exporters ) ? $exporters : array();
		$exporters['blazing-sun'] = array(
			'exporter_friendly_name' => __( 'Blazing Sun Theme', 'blazing-sun' ),
			'callback'               => array( $this, 'export_theme_data' ),
		);

		return $exporters;
	}

	/**
	 * @param array<string,array<string,mixed>> $erasers Registered erasers.
	 * @return array<string,array<string,mixed>>
	 */
	public function register_eraser( mixed $erasers ): array {
		$erasers                = is_array( $erasers ) ? $erasers : array();
		$erasers['blazing-sun'] = array(
			'eraser_friendly_name' => __( 'Blazing Sun Theme', 'blazing-sun' ),
			'callback'             => array( $this, 'erase_theme_data' ),
		);

		return $erasers;
	}

	/**
	 * WordPress exporter callback.
	 *
	 * @return array{data:array<int,array<string,mixed>>,done:bool}
	 */
	public function export_theme_data( string $email, int $page = 1 ): array {
		$user     = get_user_by( 'email', $email );
		$user_id  = $user ? (int) $user->ID : 0;
		$messages = $this->message_ids( $user_id, $email, max( 1, $page ) );
		$items    = array();

		foreach ( $messages as $message_id ) {
			$items[] = $this->message_item( $message_id );
		}
		if ( 1 === $page && $user_id > 0 ) {
			$items = array_merge( $items, $this->account_items( $user_id ) );
		}

		return array(
			'data' => $items,
			'done' => count( $messages ) < self::PER_PAGE,
		);
	}

	/**
	 * WordPress eraser callback: deletes contact messages, the uploaded
	 * avatar and the profile details; consent records and policy
	 * acceptances are kept as proof but no longer point to the person.
	 *
	 * @return array{items_removed:bool,items_retained:bool,messages:array<int,string>,done:bool}
	 */
	public function erase_theme_data( string $email, int $page = 1 ): array {
		$user     = get_user_by( 'email', $email );
		$user_id  = $user ? (int) $user->ID : 0;
		$retained = false;
		// Always the first page: deleting shifts the rest forward.
		$messages = $this->message_ids( $user_id, $email, 1 );
		$removed  = count( $messages ) > 0;

		foreach ( $messages as $message_id ) {
			$this->delete_message_files( $message_id );
			if ( ! wp_delete_post( $message_id, true ) ) {
				$retained = true;
			}
		}

		if ( 1 === $page && $user_id > 0 ) {
			$avatar_id = (int) get_user_meta( $user_id, 'bs_avatar_id', true );
			if ( $avatar_id > 0 ) {
				wp_delete_attachment( $avatar_id, true );
				delete_user_meta( $user_id, 'bs_avatar_id' );
				$removed = true;
			}
			$removed = ProfileDetails::erase( $user_id ) || $removed;
			$removed = $this->consents->anonymise_for_user( $user_id ) > 0 || $removed;
			$removed = $this->policies->anonymise_for_user( $user_id ) > 0 || $removed;
		}

		$messages = $retained ? array( __( 'Some contact messages could not be deleted.', 'blazing-sun' ) ) : array();
		if ( 1 === $page && $user_id > 0 ) {
			$messages[] = __( 'Cookie consent records and policy acceptances were anonymised and kept as proof of consent.', 'blazing-sun' );
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => $messages,
			// Stop when a full page could not be deleted, or the same page would be retried forever.
			'done'           => $retained || count( $messages ) < self::PER_PAGE,
		);
	}

	/**
	 * Runs every registered exporter (WordPress core, plugins, this theme)
	 * and groups the result for display.
	 *
	 * @return array<int,array{key:string,label:string,items:array<int,array<int,array{name:string,value:string}>>}>
	 */
	public function export_all( string $email ): array {
		$groups = array();

		foreach ( $this->callbacks( 'wp_privacy_personal_data_exporters' ) as $callback ) {
			for ( $page = 1; $page <= self::MAX_PAGES; $page++ ) {
				$result = call_user_func( $callback, $email, $page );
				if ( ! is_array( $result ) ) {
					break;
				}
				foreach ( (array) ( $result['data'] ?? array() ) as $item ) {
					$group_id                       = (string) ( $item['group_id'] ?? 'other' );
					$groups[ $group_id ]['key']     = $group_id;
					$groups[ $group_id ]['label']   = (string) ( $item['group_label'] ?? $group_id );
					$groups[ $group_id ]['items'][] = $this->plain_fields( (array) ( $item['data'] ?? array() ) );
				}
				if ( ! empty( $result['done'] ) ) {
					break;
				}
			}
		}

		return array_values( $groups );
	}

	/**
	 * Runs every registered eraser for the address.
	 *
	 * @return bool False when something had to be kept.
	 */
	public function erase_all( string $email ): bool {
		$clean = true;

		foreach ( $this->callbacks( 'wp_privacy_personal_data_erasers' ) as $callback ) {
			for ( $page = 1; $page <= self::MAX_PAGES; $page++ ) {
				$result = call_user_func( $callback, $email, $page );
				if ( ! is_array( $result ) ) {
					break;
				}
				$clean = $clean && empty( $result['items_retained'] );
				if ( ! empty( $result['done'] ) ) {
					break;
				}
			}
		}

		return $clean;
	}

	/**
	 * @return array<int,callable>
	 */
	private function callbacks( string $filter ): array {
		$registered = apply_filters( $filter, array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- WordPress core filter.
		$callbacks  = array();

		foreach ( array_slice( is_array( $registered ) ? $registered : array(), 0, self::MAX_CALLBACKS ) as $entry ) {
			if ( is_array( $entry ) && isset( $entry['callback'] ) && is_callable( $entry['callback'] ) ) {
				$callbacks[] = $entry['callback'];
			}
		}

		return $callbacks;
	}

	/**
	 * Ids of the contact messages sent by this person, checked one by one
	 * so a loose query can never hand someone else's message to export or delete.
	 *
	 * @return array<int,int>
	 */
	private function message_ids( int $user_id, string $email, int $page ): array {
		$clauses = array(
			'relation' => 'OR',
			array(
				'key'   => '_bs_msg_sender_email',
				'value' => $email,
			),
		);
		if ( $user_id > 0 ) {
			$clauses[] = array(
				'key'   => '_bs_msg_user_id',
				'value' => $user_id,
				'type'  => 'NUMERIC',
			);
		}

		$posts = get_posts(
			array(
				'post_type'        => ContactMessageCpt::POST_TYPE,
				'post_status'      => 'any',
				'posts_per_page'   => self::PER_PAGE,
				'paged'            => $page,
				'fields'           => 'ids',
				'suppress_filters' => false,
				'meta_query'       => $clauses, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- rare, on-demand privacy request.
			)
		);

		$ids = array();
		foreach ( $posts as $post ) {
			$id = is_object( $post ) ? (int) $post->ID : (int) $post;
			if ( $this->owns_message( $id, $user_id, $email ) ) {
				$ids[] = $id;
			}
		}

		return $ids;
	}

	/** Files the sender uploaded with a message live in the media library. */
	private function delete_message_files( int $message_id ): void {
		$files = json_decode( (string) get_post_meta( $message_id, '_bs_msg_attachments', true ), true );

		foreach ( array_slice( is_array( $files ) ? $files : array(), 0, self::PER_PAGE ) as $file ) {
			$attachment_id = is_array( $file ) ? (int) ( $file['id'] ?? 0 ) : 0;
			if ( $attachment_id > 0 ) {
				wp_delete_attachment( $attachment_id, true );
			}
		}
	}

	private function owns_message( int $message_id, int $user_id, string $email ): bool {
		$sender_email = (string) get_post_meta( $message_id, '_bs_msg_sender_email', true );
		$sender_id    = (int) get_post_meta( $message_id, '_bs_msg_user_id', true );

		return ( '' !== $email && 0 === strcasecmp( $sender_email, $email ) ) || ( $user_id > 0 && $sender_id === $user_id );
	}

	/**
	 * @return array<string,mixed>
	 */
	private function message_item( int $message_id ): array {
		$data = array(
			array(
				'name'  => __( 'Subject', 'blazing-sun' ),
				'value' => get_the_title( $message_id ),
			),
		);
		foreach ( self::MESSAGE_FIELDS as $meta_key => $label ) {
			$value = get_post_meta( $message_id, $meta_key, true );
			if ( '' !== $value && '[]' !== $value ) {
				$data[] = array(
					'name'  => $label,
					'value' => $value,
				);
			}
		}

		return array(
			'group_id'    => 'bs-contact-messages',
			'group_label' => __( 'Contact messages', 'blazing-sun' ),
			'item_id'     => 'bs-message-' . $message_id,
			'data'        => $data,
		);
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function account_items( int $user_id ): array {
		$avatar_id = (int) get_user_meta( $user_id, 'bs_avatar_id', true );
		$items     = array(
			array(
				'group_id'    => 'bs-account',
				'group_label' => __( 'Account', 'blazing-sun' ),
				'item_id'     => 'bs-account-' . $user_id,
				'data'        => array(
					array(
						'name'  => __( 'Account activated', 'blazing-sun' ),
						'value' => '1' === (string) get_user_meta( $user_id, 'bs_account_active', true ) ? __( 'Yes', 'blazing-sun' ) : __( 'No', 'blazing-sun' ),
					),
					array(
						'name'  => __( 'Profile photo', 'blazing-sun' ),
						'value' => $avatar_id > 0 ? (string) wp_get_attachment_url( $avatar_id ) : __( 'None', 'blazing-sun' ),
					),
				),
			),
		);

		$details = ProfileDetails::get( $user_id );
		$fields  = array();
		foreach ( ProfileDetails::labels() as $field => $label ) {
			$value = $details[ $field ];
			if ( is_bool( $value ) ) {
				$value = $value ? __( 'Yes', 'blazing-sun' ) : __( 'No', 'blazing-sun' );
			}
			if ( '' !== $value ) {
				$fields[] = self::field( $label, $value );
			}
		}
		if ( array() !== $fields ) {
			$items[] = self::item( 'bs-profile-details', __( 'Profile details', 'blazing-sun' ), 'bs-details-' . $user_id, $fields );
		}

		foreach ( $this->consents->for_user( $user_id ) as $row ) {
			$items[] = self::item(
				'bs-consents',
				__( 'Cookie consent records', 'blazing-sun' ),
				'bs-consent-' . $row['id'],
				array(
					self::field( __( 'Date (UTC)', 'blazing-sun' ), $row['created_at'] ),
					self::field( __( 'Consent ID', 'blazing-sun' ), $row['consent_id'] ?? '' ),
					self::field( __( 'Action', 'blazing-sun' ), $row['action'] ?? '' ),
					self::field( __( 'Allowed', 'blazing-sun' ), '' === trim( ( $row['categories'] ?? '' ) . ( $row['choices'] ?? '' ) ) ? __( 'Necessary only', 'blazing-sun' ) : trim( ( $row['categories'] ?? '' ) . ',' . ( $row['choices'] ?? '' ), ',' ) ),
					self::field( __( 'Page', 'blazing-sun' ), $row['page'] ?? '' ),
					self::field( __( 'IP address (shortened)', 'blazing-sun' ), $row['ip'] ?? '' ),
					self::field( __( 'Browser', 'blazing-sun' ), $row['user_agent'] ?? '' ),
				)
			);
		}

		foreach ( $this->policies->acceptances( $user_id ) as $row ) {
			$items[] = self::item(
				'bs-acceptances',
				__( 'Accepted policies', 'blazing-sun' ),
				'bs-acceptance-' . ( $row['id'] ?? $row['document'] . $row['version'] ),
				array(
					self::field( __( 'Document', 'blazing-sun' ), $row['document'] ),
					self::field( __( 'Version', 'blazing-sun' ), $row['version'] ),
					self::field( __( 'Date (UTC)', 'blazing-sun' ), $row['accepted_at'] ),
				)
			);
		}

		foreach ( $this->requests->list( array( 'user_id' => $user_id ) ) as $row ) {
			$items[] = self::item(
				'bs-requests',
				__( 'Privacy requests', 'blazing-sun' ),
				'bs-request-' . $row['id'],
				array(
					self::field( __( 'Reference', 'blazing-sun' ), $row['uuid'] ),
					self::field( __( 'Type', 'blazing-sun' ), GdprMailer::type_label( (string) $row['type'] ) ),
					self::field( __( 'Status', 'blazing-sun' ), $row['status'] ),
					self::field( __( 'Details', 'blazing-sun' ), $row['details'] ?? '' ),
					self::field( __( 'Date (UTC)', 'blazing-sun' ), $row['created_at'] ),
				)
			);
		}

		return $items;
	}

	/**
	 * @return array{name:string,value:string}
	 */
	private static function field( string $name, mixed $value ): array {
		return array(
			'name'  => $name,
			'value' => null === $value ? '' : (string) $value,
		);
	}

	/**
	 * @param array<int,array{name:string,value:string}> $data Fields.
	 * @return array<string,mixed> One exporter item.
	 */
	private static function item( string $group_id, string $group_label, string $item_id, array $data ): array {
		return array(
			'group_id'    => $group_id,
			'group_label' => $group_label,
			'item_id'     => $item_id,
			'data'        => $data,
		);
	}

	/**
	 * @param array<int,mixed> $fields Exporter name / value pairs; values may hold HTML.
	 * @return array<int,array{name:string,value:string}>
	 */
	private function plain_fields( array $fields ): array {
		$plain = array();
		foreach ( $fields as $field ) {
			if ( is_array( $field ) && isset( $field['name'] ) ) {
				$value   = $field['value'] ?? '';
				$plain[] = array(
					'name'  => (string) $field['name'],
					'value' => wp_strip_all_tags( is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value ) ),
				);
			}
		}

		return $plain;
	}
}
