<?php
/**
 * Marketplace emails in the store's own email layout (templates/email/layout.php of BS Store).
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Service;

/**
 * Sends with wp_mail as HTML; every value is escaped by the layout.
 */
final class SellerMailer {

	/**
	 * Constructor.
	 *
	 * @param string $layout Absolute path of BS Store's templates/email/layout.php.
	 */
	public function __construct( private readonly string $layout ) {}

	/**
	 * Sends one email; a failure is logged.
	 *
	 * @param string                $to         Recipient.
	 * @param string                $subject    Subject (the site name is put in front).
	 * @param array<int,string>     $paragraphs Text paragraphs.
	 * @param array<string,string>  $details    Label => value table.
	 * @param array{url:string,label:string}|null $link Button.
	 */
	public function send( string $to, string $subject, array $paragraphs, array $details = array(), ?array $link = null ): bool {
		if ( false === is_email( $to ) ) {
			return false;
		}
		$shop = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$html = $this->render(
			array(
				'shop'       => $shop,
				'heading'    => $subject,
				'paragraphs' => $paragraphs,
				'details'    => $details,
				'link'       => $link,
				'order'      => null,
			)
		);
		$sent = wp_mail( $to, '[' . $shop . '] ' . $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
		if ( ! $sent ) {
			Log::write( 'Email "' . $subject . '" to ' . $to . ' was not sent.' );
		}

		return $sent;
	}

	/**
	 * HTML of the email.
	 *
	 * @param array<string,mixed> $bs_store Layout data (the layout reads $bs_store).
	 */
	private function render( array $bs_store ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- read by the layout.
		ob_start();
		require $this->layout;

		return (string) ob_get_clean();
	}
}
