<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Gdpr;

use BlazingSun\Cpt\ContactMessageCpt;
use BlazingSun\Gdpr\ConsentLog;
use BlazingSun\Gdpr\PersonalData;
use PHPUnit\Framework\TestCase;

final class PersonalDataTest extends TestCase {

	private PersonalData $personal_data;
	private ConsentLog $consents;
	private int $user_id;

	protected function setUp(): void {
		$GLOBALS['bs_test_users']               = array();
		$GLOBALS['bs_test_user_meta']           = array();
		$GLOBALS['bs_test_posts']               = array();
		$GLOBALS['bs_test_post_meta']           = array();
		$GLOBALS['bs_test_filters']             = array();
		$GLOBALS['bs_test_deleted_attachments'] = array();
		$GLOBALS['bs_test_next_user_id']        = 1;

		/* In-memory stand-in for the consent table. */
		$this->consents = new class() extends ConsentLog {
			/** @var array<int,array<string,string>> */
			public array $rows = array();

			public function for_user( int $user_id ): array {
				return array_values( array_filter( $this->rows, static fn( array $row ): bool => (int) $row['user_id'] === $user_id ) );
			}

			public function delete_for_user( int $user_id ): int {
				$before     = count( $this->rows );
				$this->rows = array_filter( $this->rows, static fn( array $row ): bool => (int) $row['user_id'] !== $user_id );
				return $before - count( $this->rows );
			}
		};

		$this->personal_data = new PersonalData( $this->consents );
		$this->user_id       = \wp_insert_user(
			array(
				'user_login' => 'ana',
				'user_email' => 'ana@example.com',
				'user_pass'  => 'Test1234!',
			)
		);
	}

	private function addMessage( int $id, string $email, int $user_id, string $attachments = '[]' ): void {
		$GLOBALS['bs_test_posts'][] = (object) array(
			'ID'          => $id,
			'post_type'   => ContactMessageCpt::POST_TYPE,
			'post_status' => 'publish',
			'post_title'  => 'Message ' . $id,
		);
		\update_post_meta( $id, '_bs_msg_sender_email', $email );
		\update_post_meta( $id, '_bs_msg_user_id', $user_id );
		\update_post_meta( $id, '_bs_msg_body', 'Body ' . $id );
		\update_post_meta( $id, '_bs_msg_attachments', $attachments );
	}

	public function test_export_holds_only_this_persons_messages(): void {
		$this->addMessage( 10, 'ana@example.com', 0 );
		$this->addMessage( 11, 'other@example.com', $this->user_id );
		$this->addMessage( 12, 'stranger@example.com', 99 );

		$export = $this->personal_data->export_theme_data( 'ana@example.com' );
		$ids    = array_column( $export['data'], 'item_id' );

		$this->assertTrue( $export['done'] );
		$this->assertContains( 'bs-message-10', $ids );
		$this->assertContains( 'bs-message-11', $ids );
		$this->assertNotContains( 'bs-message-12', $ids );
	}

	public function test_export_includes_account_and_consent_records(): void {
		$this->consents->rows[] = array(
			'id'         => '1',
			'user_id'    => (string) $this->user_id,
			'choices'    => 'statistics',
			'ip'         => '10.0.0.0',
			'created_at' => '2026-12-07 10:00:00',
		);

		$groups = array_column( $this->personal_data->export_theme_data( 'ana@example.com' )['data'], 'group_id' );

		$this->assertContains( 'bs-account', $groups );
		$this->assertContains( 'bs-consents', $groups );
	}

	public function test_erase_deletes_messages_files_avatar_and_consents_but_nothing_of_others(): void {
		$this->addMessage( 10, 'ana@example.com', $this->user_id, '[{"id":77,"url":"x"}]' );
		$this->addMessage( 12, 'stranger@example.com', 99 );
		\update_user_meta( $this->user_id, 'bs_avatar_id', 55 );
		$this->consents->rows[] = array(
			'id'      => '1',
			'user_id' => (string) $this->user_id,
		);

		$result = $this->personal_data->erase_theme_data( 'ana@example.com' );

		$this->assertTrue( $result['items_removed'] );
		$this->assertFalse( $result['items_retained'] );
		$this->assertTrue( $result['done'] );
		$this->assertSame( array( 12 ), array_values( array_map( static fn( object $post ): int => $post->ID, $GLOBALS['bs_test_posts'] ) ) );
		$this->assertSame( array( 77, 55 ), $GLOBALS['bs_test_deleted_attachments'] );
		$this->assertSame( '', \get_user_meta( $this->user_id, 'bs_avatar_id', true ) );
		$this->assertSame( array(), $this->consents->rows );
	}

	public function test_erase_for_unknown_email_removes_nothing(): void {
		$this->addMessage( 12, 'stranger@example.com', 99 );

		$result = $this->personal_data->erase_theme_data( 'nobody@example.com' );

		$this->assertFalse( $result['items_removed'] );
		$this->assertCount( 1, $GLOBALS['bs_test_posts'] );
	}

	public function test_export_all_groups_every_registered_exporter_and_strips_html(): void {
		$GLOBALS['bs_test_filters']['wp_privacy_personal_data_exporters'] = array(
			array( $this->personal_data, 'register_exporter' ),
			static fn( array $exporters ): array => $exporters + array(
				'core' => array(
					'callback' => static fn(): array => array(
						'data' => array(
							array(
								'group_id'    => 'user',
								'group_label' => 'User',
								'data'        => array(
									array(
										'name'  => 'URL',
										'value' => '<a href="https://x.test">x.test</a>',
									),
								),
							),
						),
						'done' => true,
					),
				),
			),
		);

		$groups = $this->personal_data->export_all( 'ana@example.com' );
		$labels = array_column( $groups, 'label' );

		$this->assertContains( 'User', $labels );
		$this->assertContains( 'Account', $labels );
		$user_group = $groups[ array_search( 'User', $labels, true ) ];
		$this->assertSame( 'x.test', $user_group['items'][0][0]['value'] );
	}
}
