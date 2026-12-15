<?php
/**
 * TCPDF with the store's footer: shop details and the page number within the current document.
 *
 * Loaded only after PdfGenerator has loaded vendor/autoload.php.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Pdf;

use TCPDF;

/**
 * No header (the templates print theirs); the footer lines change per document.
 */
final class StorePdf extends TCPDF {

	/**
	 * Footer lines of the document being written.
	 *
	 * @var string[]
	 */
	private array $footer_lines = array();

	/**
	 * Sets the footer lines of the document that starts now.
	 *
	 * @param string[] $lines Plain-text lines.
	 */
	public function set_footer_lines( array $lines ): void {
		$this->footer_lines = $lines;
	}

	/**
	 * Prints the footer of a page.
	 */
	public function Footer(): void { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- TCPDF method name.
		$this->SetY( -18 );
		$this->SetFont( 'dejavusans', '', 7 );
		$this->SetTextColor( 90, 90, 90 );
		foreach ( $this->footer_lines as $line ) {
			$this->Cell( 0, 3.5, $line, 0, 1, 'C' );
		}
		/* translators: 1: page number, 2: number of pages. */
		$this->Cell( 0, 3.5, sprintf( __( 'Page %1$s of %2$s', 'bs-store' ), $this->getPageNumGroupAlias(), $this->getPageGroupAlias() ), 0, 0, 'R' );
	}
}
