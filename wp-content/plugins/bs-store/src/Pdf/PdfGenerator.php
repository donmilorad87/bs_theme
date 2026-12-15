<?php
/**
 * Turns document data into one PDF with TCPDF (vendor/, loaded only here).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Pdf;

use Throwable;

/**
 * Every document starts on a new page and numbers its own pages; DejaVu Sans covers Serbian Latin and Cyrillic.
 */
final class PdfGenerator {

	/**
	 * Constructor.
	 *
	 * @param string $plugin_dir Absolute path of the plugin folder.
	 */
	public function __construct( private readonly string $plugin_dir ) {}

	/**
	 * The PDF of several documents, null when TCPDF is missing or failed (logged).
	 *
	 * @param array<int,array{template:string,data:array<string,mixed>}> $documents Template name in templates/pdf/ and its data.
	 */
	public function render( array $documents ): ?string {
		$autoload = $this->plugin_dir . '/vendor/autoload.php';
		if ( ! is_readable( $autoload ) ) {
			self::log( 'vendor/autoload.php is missing: run composer install --no-dev in the plugin folder and upload vendor/.' );
			return null;
		}
		require_once $autoload;
		try {
			$pdf = new StorePdf( 'P', 'mm', 'A4', true, 'UTF-8', false );
			$pdf->SetCreator( 'BS Store' );
			$pdf->setPrintHeader( false );
			$pdf->SetMargins( 12, 12, 12 );
			$pdf->SetAutoPageBreak( true, 26 );
			$pdf->setFooterMargin( 22 );
			foreach ( $documents as $document ) {
				$pdf->startPageGroup();
				$pdf->AddPage();
				// After AddPage: the previous page's footer is printed while AddPage closes it.
				$pdf->set_footer_lines( $document['data']['footer'] ?? array() );
				$pdf->SetFont( 'dejavusans', '', 9 );
				$pdf->writeHTML( $this->html( $document['template'], $document['data'] ) );
			}

			return $pdf->Output( 'document.pdf', 'S' );
		} catch ( Throwable $e ) {
			self::log( 'Making a PDF failed: ' . $e->getMessage() );
			return null;
		}
	}

	/**
	 * Sends a PDF to the browser and ends the request; a page with an error when it cannot be made.
	 *
	 * @param array<int,array{template:string,data:array<string,mixed>}> $documents Documents.
	 * @param string                                                     $filename  File name offered to the browser.
	 * @param bool                                                       $inline    Open in the browser (BS_DISPLAY_PDF_INLINE) instead of downloading.
	 */
	public function send( array $documents, string $filename, bool $inline = true ): never {
		$pdf = $this->render( $documents );
		if ( null === $pdf ) {
			wp_die( esc_html__( 'The PDF could not be made. The details are in the error log.', 'bs-store' ), '', array( 'response' => 500 ) );
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PDF; every value in it was escaped by the templates.
		exit;
	}

	/**
	 * HTML of one document.
	 *
	 * @param string              $template Template name.
	 * @param array<string,mixed> $bs_store Template data.
	 */
	private function html( string $template, array $bs_store ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- $bs_store is read by the template.
		ob_start();
		require $this->plugin_dir . '/templates/pdf/' . sanitize_file_name( $template ) . '.php';

		return (string) ob_get_clean();
	}

	/**
	 * Leaves a trace.
	 *
	 * @param string $message What went wrong.
	 */
	private static function log( string $message ): void {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed PDF must leave a trace.
		error_log( '[bs-store] ' . $message );
	}
}
