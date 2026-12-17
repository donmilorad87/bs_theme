<?php
/**
 * ProcessingRegister — records of processing activities (Art. 30), seeded
 * with what this site does itself.
 *
 * @package BlazingSun\Gdpr
 */

declare(strict_types=1);

namespace BlazingSun\Gdpr;

class ProcessingRegister extends RecordTable {

	public const BASES   = array( 'consent', 'contract', 'legal_obligation', 'vital_interests', 'public_task', 'legitimate_interests' );
	public const ROLES   = array( 'controller', 'processor' );
	public const COLUMNS = array( 'name', 'purpose', 'legal_basis', 'legitimate_interest', 'data_subjects', 'data_categories', 'special_categories', 'special_categories_note', 'recipients', 'third_country_transfers', 'safeguards', 'retention', 'security_measures', 'role' );

	protected function key(): string {
		return 'processing';
	}

	/**
	 * @param array<string,mixed> $raw Submitted fields.
	 * @return array{data:array<string,mixed>,errors:array<int,string>}
	 */
	public static function clean( array $raw ): array {
		$data = array();
		foreach ( self::COLUMNS as $column ) {
			$data[ $column ] = self::text( $raw, $column, 'name' !== $column );
		}
		$data['legal_basis']        = in_array( $raw['legal_basis'] ?? '', self::BASES, true ) ? (string) $raw['legal_basis'] : 'consent';
		$data['role']               = in_array( $raw['role'] ?? '', self::ROLES, true ) ? (string) $raw['role'] : 'controller';
		$data['special_categories'] = empty( $raw['special_categories'] ) ? 0 : 1;

		$errors = array();
		if ( '' === $data['name'] ) {
			$errors[] = __( 'Give the activity a name.', 'blazing-sun' );
		}
		if ( 'legitimate_interests' === $data['legal_basis'] && '' === $data['legitimate_interest'] ) {
			$errors[] = __( 'Describe the legitimate interest.', 'blazing-sun' );
		}

		return array(
			'data'   => $data,
			'errors' => $errors,
		);
	}

	/** Adds the site's own activities when the register is empty. */
	public function seed(): void {
		if ( array() !== $this->all() ) {
			return;
		}
		foreach ( self::defaults() as $row ) {
			$this->save( 0, $row + array_fill_keys( self::COLUMNS, '' ) + array( 'role' => 'controller' ) );
		}
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function defaults(): array {
		$months = GdprSettings::get()['consent_months'];

		return array(
			array(
				'name'              => __( 'User accounts', 'blazing-sun' ),
				'purpose'           => __( 'Registration, sign-in and the profile page.', 'blazing-sun' ),
				'legal_basis'       => 'contract',
				'data_subjects'     => __( 'Registered users', 'blazing-sun' ),
				'data_categories'   => __( 'Username, email address, name, password hash, profile photo, profile details', 'blazing-sun' ),
				'retention'         => __( 'Until the account is deleted', 'blazing-sun' ),
				'security_measures' => __( 'Hashed passwords, HTTPS, rate-limited sign-in, access limited to administrators', 'blazing-sun' ),
			),
			array(
				'name'                => __( 'Site content and comments', 'blazing-sun' ),
				'purpose'             => __( 'Publishing posts and pages written by the site team.', 'blazing-sun' ),
				'legal_basis'         => 'legitimate_interests',
				'legitimate_interest' => __( 'Running the website', 'blazing-sun' ),
				'data_subjects'       => __( 'Authors', 'blazing-sun' ),
				'data_categories'     => __( 'Name, content', 'blazing-sun' ),
				'retention'           => __( 'While the content is published', 'blazing-sun' ),
			),
			array(
				'name'                => __( 'Contact form', 'blazing-sun' ),
				'purpose'             => __( 'Answering messages sent through the contact form.', 'blazing-sun' ),
				'legal_basis'         => 'legitimate_interests',
				'legitimate_interest' => __( 'Answering enquiries', 'blazing-sun' ),
				'data_subjects'       => __( 'People who send a message', 'blazing-sun' ),
				'data_categories'     => __( 'Name, email address, phone number, message, attachments, IP address', 'blazing-sun' ),
				'retention'           => __( 'Until deleted by the site team or on request', 'blazing-sun' ),
			),
			array(
				'name'            => __( 'Cookie consent log', 'blazing-sun' ),
				'purpose'         => __( 'Proof of consent (Art. 7(1)).', 'blazing-sun' ),
				'legal_basis'     => 'legal_obligation',
				'data_subjects'   => __( 'Visitors', 'blazing-sun' ),
				'data_categories' => __( 'Consent id, choices, shortened IP address, browser, page, date', 'blazing-sun' ),
				/* translators: %d: number of months */
				'retention'       => sprintf( __( '%d months', 'blazing-sun' ), $months ),
			),
			array(
				'name'                => __( 'Server logs', 'blazing-sun' ),
				'purpose'             => __( 'Security and troubleshooting.', 'blazing-sun' ),
				'legal_basis'         => 'legitimate_interests',
				'legitimate_interest' => __( 'Keeping the site secure', 'blazing-sun' ),
				'data_subjects'       => __( 'Visitors', 'blazing-sun' ),
				'data_categories'     => __( 'IP address, browser, pages requested, date', 'blazing-sun' ),
				'recipients'          => __( 'Hosting provider', 'blazing-sun' ),
				'retention'           => __( 'As set by the hosting provider', 'blazing-sun' ),
			),
			array(
				'name'            => __( 'Emails', 'blazing-sun' ),
				'purpose'         => __( 'Account, request and service emails.', 'blazing-sun' ),
				'legal_basis'     => 'contract',
				'data_subjects'   => __( 'Users and people who contact the site', 'blazing-sun' ),
				'data_categories' => __( 'Email address, name, message content', 'blazing-sun' ),
				'recipients'      => __( 'Email (SMTP) provider', 'blazing-sun' ),
				'retention'       => __( 'As set by the email provider', 'blazing-sun' ),
			),
		);
	}
}
