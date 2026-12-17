<?php
/**
 * EmailTemplates — the emails the theme sends ("events"), the template
 * post type that can replace each one, and the rendering of a template.
 *
 * A template is a post of type bs_email_template built from the email
 * blocks. The newest published template assigned to an event is used;
 * with none, Services\EmailTemplate sends its built-in email.
 *
 * @package BlazingSun\Email
 */

declare(strict_types=1);

namespace BlazingSun\Email;

use WP_Post;

final class EmailTemplates {

	public const POST_TYPE    = 'bs_email_template';
	public const META_EVENT   = '_bs_email_event';
	public const META_SUBJECT = '_bs_email_subject';
	/** Block slugs, each registered as blazing-sun/email-<slug>. */
	public const BLOCKS = array( 'heading', 'text', 'button', 'image', 'box', 'divider', 'spacer' );
	/** Placeholders every email has. */
	public const COMMON_PLACEHOLDERS = array( 'site_name', 'site_url', 'year' );

	/**
	 * Templates found in this request, by event; false when there is none.
	 *
	 * @var array<string,WP_Post|false>
	 */
	private static array $found = array();

	/**
	 * @return array<string,array{label:string,placeholders:array<int,string>}>
	 */
	public static function events(): array {
		return array(
			'activation_code'               => self::event( __( 'Account activation code', 'blazing-sun' ), array( 'code' ) ),
			'activation_success'            => self::event( __( 'Account activated', 'blazing-sun' ) ),
			'forgot_password_code'          => self::event( __( 'Password reset code', 'blazing-sun' ), array( 'code' ) ),
			'password_reset_success'        => self::event( __( 'Password was reset', 'blazing-sun' ) ),
			'password_changed_from_profile' => self::event( __( 'Password changed on the profile page', 'blazing-sun' ) ),
			'contact_notification'          => self::event( __( 'Contact form: message for the site team', 'blazing-sun' ), array( 'sender_name', 'sender_email', 'sender_phone', 'message', 'department' ) ),
			'contact_confirmation'          => self::event( __( 'Contact form: confirmation for the sender', 'blazing-sun' ), array( 'sender_name', 'department' ) ),
			'contact_reply'                 => self::event( __( 'Contact form: reply to the sender', 'blazing-sun' ), array( 'subject', 'reply', 'admin_name' ) ),
			'gdpr_request_verify'           => self::event( __( 'Privacy request: confirm the email address', 'blazing-sun' ), array( 'link', 'type' ) ),
			'gdpr_request_received'         => self::event( __( 'Privacy request: receipt for the person', 'blazing-sun' ), array( 'reference', 'type', 'due_date' ) ),
			'gdpr_request_admin'            => self::event( __( 'Privacy request: new request for the site team', 'blazing-sun' ), array( 'reference', 'type', 'email', 'due_date', 'link' ) ),
			'gdpr_request_extended'         => self::event( __( 'Privacy request: deadline extended', 'blazing-sun' ), array( 'reference', 'due_date', 'reason' ) ),
			'gdpr_request_completed'        => self::event( __( 'Privacy request: completed', 'blazing-sun' ), array( 'reference', 'response' ) ),
			'gdpr_request_rejected'         => self::event( __( 'Privacy request: refused', 'blazing-sun' ), array( 'reference', 'response' ) ),
			'gdpr_overdue_digest'           => self::event( __( 'GDPR: overdue requests and breach deadlines (site team)', 'blazing-sun' ), array( 'summary' ) ),
			'gdpr_account_deleted'          => self::event( __( 'Account deleted', 'blazing-sun' ) ),
			'gdpr_inactive_warning'         => self::event( __( 'Inactive account will be deleted', 'blazing-sun' ), array( 'date', 'login_url' ) ),
			'gdpr_breach_notice'            => self::event( __( 'Personal data breach: notice to the people affected', 'blazing-sun' ), array( 'message' ) ),
		);
	}

	/**
	 * @param array<int,string> $placeholders Placeholders besides the common ones.
	 * @return array{label:string,placeholders:array<int,string>}
	 */
	private static function event( string $label, array $placeholders = array() ): array {
		return array(
			'label'        => $label,
			'placeholders' => $placeholders,
		);
	}

	/** The template in use for an event, or null. */
	public static function find( string $event ): ?WP_Post {
		if ( ! isset( self::$found[ $event ] ) ) {
			$posts = get_posts(
				array(
					'post_type'        => self::POST_TYPE,
					'post_status'      => 'publish',
					'posts_per_page'   => 1,
					'orderby'          => 'date',
					'order'            => 'DESC',
					'suppress_filters' => false,
					'meta_key'         => self::META_EVENT, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one small lookup per email sent.
					'meta_value'       => $event, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				)
			);

			self::$found[ $event ] = isset( $posts[0] ) && $posts[0] instanceof WP_Post ? $posts[0] : false;
		}

		return self::$found[ $event ] instanceof WP_Post ? self::$found[ $event ] : null;
	}

	/**
	 * Subject and body of a template with the placeholders filled in.
	 *
	 * @param array<string,scalar> $values Placeholder name => value.
	 * @return array{subject:string,body:string}
	 */
	public static function render( WP_Post $template, array $values ): array {
		EmailBlockRenderer::set_values(
			$values + array(
				'site_name' => (string) get_bloginfo( 'name' ),
				'site_url'  => (string) home_url( '/' ),
				'year'      => gmdate( 'Y' ),
			)
		);
		try {
			return array(
				'subject' => EmailBlockRenderer::fill_plain( (string) get_post_meta( $template->ID, self::META_SUBJECT, true ) ),
				'body'    => do_blocks( $template->post_content ),
			);
		} finally {
			EmailBlockRenderer::set_values( array() );
		}
	}

	/**
	 * Example values, for the preview.
	 *
	 * @return array<string,string>
	 */
	public static function sample_values(): array {
		return array(
			'code'         => '123456',
			'sender_name'  => 'Jane Doe',
			'sender_email' => 'jane@example.com',
			'sender_phone' => '+1 555 0100',
			'message'      => "Hello,\nthis is an example message.",
			'department'   => 'Contact Us',
			'subject'      => 'Question about my order',
			'reply'        => "Hello Jane,\nthank you for your message.",
			'admin_name'   => 'Site team',
		);
	}

	/**
	 * Block markup that repeats the built-in email of an event: a starting point to edit.
	 */
	public static function starter( string $event ): string {
		$text  = static fn( string $content ): array => array( 'text', array( 'content' => $content ) );
		$small = static fn( string $content ): array => array( 'text', array( 'content' => '<em>' . $content . '</em>' ) );
		$code  = array( 'box', array( 'content' => '{code}' ) );
		$quote = static fn( string $content ): array => array(
			'box',
			array(
				'content' => $content,
				'variant' => 'quote',
			),
		);

		$starters = array(
			'activation_code'               => array( 'Activate Your Account', $text( 'Welcome! Please activate your account using the code below:' ), $code, $text( 'This code expires in <strong>30 minutes</strong>.' ), $small( 'If you did not create an account, please ignore this email.' ) ),
			'activation_success'            => array( 'Account Activated', $text( 'Your account has been successfully activated!' ), $text( 'You can now log in and start using all features.' ) ),
			'forgot_password_code'          => array( 'Password Reset Code', $text( 'You requested a password reset. Use the code below to verify your identity:' ), $code, $text( 'This code expires in <strong>15 minutes</strong>.' ), $small( 'If you did not request this, please ignore this email.' ) ),
			'password_reset_success'        => array( 'Password Reset Successful', $text( 'Your password has been successfully reset.' ), $text( 'You can now log in with your new password.' ), $small( 'If you did not make this change, please contact support immediately.' ) ),
			'password_changed_from_profile' => array( 'Password Changed', $text( 'Your password has been changed from your profile.' ), $small( 'If you did not make this change, please reset your password immediately or contact support.' ) ),
			'contact_notification'          => array( 'New Contact Message', $small( 'Via: {department}' ), $text( '<strong>Name:</strong> {sender_name}<br><strong>Email:</strong> {sender_email}<br><strong>Phone:</strong> {sender_phone}' ), $quote( '{message}' ) ),
			'contact_confirmation'          => array( 'Message Received', $text( 'Hi {sender_name},' ), $text( 'Thank you for contacting us. Your message has been received and our team will review it shortly.' ), $small( 'Department: {department}' ), $small( 'You will receive a reply at this email address. Please do not reply to this automated message.' ) ),
			'contact_reply'                 => array( 'Reply to Your Message', $text( 'You have received a reply to your message:' ), $small( 'Re: {subject}' ), $quote( '{reply}' ), $small( 'Replied by: {admin_name}' ) ),
			'gdpr_request_verify'           => array( 'Confirm Your Privacy Request', $text( 'We received a privacy request ({type}) for this email address. Open this link within 48 hours to confirm it:' ), $quote( '{link}' ), $small( 'If you did not send this request, ignore this email.' ) ),
			'gdpr_request_received'         => array( 'Privacy Request Received', $text( 'Your request ({type}) has been received.' ), $text( 'Reference: <strong>{reference}</strong><br>We will answer by: <strong>{due_date}</strong>' ) ),
			'gdpr_request_admin'            => array( 'New Privacy Request', $text( 'Type: {type}<br>From: {email}<br>Reference: {reference}<br>Answer by: <strong>{due_date}</strong>' ), $text( '{link}' ) ),
			'gdpr_request_extended'         => array( 'Privacy Request: More Time Needed', $text( 'We need more time to answer your request {reference}. New date: <strong>{due_date}</strong>.' ), $quote( '{reason}' ) ),
			'gdpr_request_completed'        => array( 'Privacy Request Completed', $text( 'Your request {reference} has been completed.' ), $quote( '{response}' ) ),
			'gdpr_request_rejected'         => array( 'Privacy Request Refused', $text( 'We cannot carry out your request {reference}.' ), $quote( '{response}' ), $small( 'You may lodge a complaint with a supervisory authority.' ) ),
			'gdpr_overdue_digest'           => array( 'GDPR Deadlines', $quote( '{summary}' ) ),
			'gdpr_account_deleted'          => array( 'Account Deleted', $text( 'Your account and the personal data linked to it have been deleted.' ), $small( 'If you did not ask for this, contact us.' ) ),
			'gdpr_inactive_warning'         => array( 'Your Account Will Be Deleted', $text( 'You have not signed in for a long time. Your account and its data will be deleted on {date}.' ), $text( 'To keep it, sign in before then: {login_url}' ) ),
			'gdpr_breach_notice'            => array( 'Important Notice About Your Data', $quote( '{message}' ) ),
		);
		if ( ! isset( $starters[ $event ] ) ) {
			return '';
		}

		$blocks = $starters[ $event ];
		$markup = self::block(
			'heading',
			array(
				'content' => (string) array_shift( $blocks ),
				'level'   => 1,
				'align'   => 'center',
			)
		);
		foreach ( $blocks as $block ) {
			$markup .= "\n\n" . self::block( $block[0], $block[1] );
		}

		return $markup;
	}

	/**
	 * @param array<string,mixed> $attributes Block attributes.
	 */
	private static function block( string $slug, array $attributes ): string {
		return '<!-- wp:blazing-sun/email-' . $slug . ' ' . serialize_block_attributes( $attributes ) . ' /-->';
	}
}
