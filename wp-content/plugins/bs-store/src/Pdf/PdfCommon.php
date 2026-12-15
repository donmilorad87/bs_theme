<?php
/**
 * What every PDF document shares: the shop block, logo, footer, dates, money and order lines.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Pdf;

use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Model\Carrier;
use BlazingSun\Store\Model\Country;
use BlazingSun\Store\Model\State;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderDetail;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\OrderPresenter;
use BlazingSun\Store\Service\ProductRepository;
use Closure;

/**
 * Values are plain text; the templates escape them.
 */
final class PdfCommon {

	/** Image types TCPDF reads without extra libraries. */
	private const IMAGE_TYPES = array( 'image/png', 'image/jpeg' );

	/** The theme's accent colour when none is set (Customizer → Email templates → Accent color). */
	private const DEFAULT_ACCENT = '#ff6b35';

	/**
	 * The theme's accent colour as #rrggbb (lower case); the default for anything that is not a hex colour.
	 *
	 * @param string $color Colour from the theme settings.
	 */
	public static function accent( string $color ): string {
		$color = strtolower( trim( $color ) );
		if ( 1 === preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $color, $m ) ) {
			return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
		}

		return 1 === preg_match( '/^#[0-9a-f]{6}$/', $color ) ? $color : self::DEFAULT_ACCENT;
	}

	/**
	 * The colour mixed over white: share 0 is white, 1 the colour itself (light backgrounds that keep dark text readable).
	 *
	 * @param string $color #rrggbb.
	 * @param float  $share Share of the colour, 0 … 1.
	 */
	public static function tint( string $color, float $share ): string {
		$share = max( 0.0, min( 1.0, $share ) );
		$out   = '#';
		foreach ( str_split( substr( self::accent( $color ), 1 ), 2 ) as $hex ) {
			$out .= sprintf( '%02x', (int) round( 255 - ( 255 - hexdec( $hex ) ) * $share ) );
		}

		return $out;
	}

	/**
	 * Lines of the shop address.
	 *
	 * @param array<string,string> $settings BS_SHOP_NAME, BS_SHOP_ADDR1, BS_SHOP_ADDR2, BS_SHOP_CODE, BS_SHOP_CITY and BS_SHOP_COUNTRY (country name).
	 * @return string[]
	 */
	public static function shop_lines( array $settings ): array {
		$lines = array(
			$settings['BS_SHOP_NAME'] ?? '',
			$settings['BS_SHOP_ADDR1'] ?? '',
			$settings['BS_SHOP_ADDR2'] ?? '',
			trim( ( $settings['BS_SHOP_CODE'] ?? '' ) . ' ' . ( $settings['BS_SHOP_CITY'] ?? '' ) ),
			$settings['BS_SHOP_STATE'] ?? '',
			$settings['BS_SHOP_COUNTRY'] ?? '',
		);

		return array_values( array_filter( array_map( 'trim', $lines ), static fn( string $line ): bool => '' !== $line ) );
	}

	/**
	 * A date range as two MySQL datetimes (whole days, earlier first), null when a date is not a real Y-m-d date.
	 *
	 * @param string $from First day, Y-m-d.
	 * @param string $to   Last day, Y-m-d.
	 * @return array{0:string,1:string}|null
	 */
	public static function date_range( string $from, string $to ): ?array {
		foreach ( array( $from, $to ) as $day ) {
			$parts = explode( '-', $day );
			if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) || ! checkdate( (int) $parts[1], (int) $parts[2], (int) $parts[0] ) ) {
				return null;
			}
		}
		$days = array( $from, $to );
		sort( $days );

		return array( $days[0] . ' 00:00:00', $days[1] . ' 23:59:59' );
	}

	/**
	 * The shop settings a document prints.
	 *
	 * @param Configuration $config Store settings.
	 * @return array<string,string>
	 */
	public static function settings( Configuration $config ): array {
		$settings = array();
		foreach ( array( 'BS_SHOP_NAME', 'BS_SHOP_ADDR1', 'BS_SHOP_ADDR2', 'BS_SHOP_CODE', 'BS_SHOP_CITY', 'BS_SHOP_PHONE', 'BS_SHOP_FAX', 'BS_SHOP_EMAIL', 'BS_SHOP_DETAILS' ) as $name ) {
			$settings[ $name ] = (string) $config->get( $name, '' );
		}
		if ( '' === $settings['BS_SHOP_NAME'] ) {
			$settings['BS_SHOP_NAME'] = (string) get_bloginfo( 'name' );
		}
		$country                     = Country::find( (int) $config->get( 'BS_SHOP_COUNTRY_ID', '0' ) );
		$settings['BS_SHOP_COUNTRY'] = null === $country ? '' : (string) $country->get( 'name' );
		$state                       = State::find( (int) $config->get( 'BS_SHOP_STATE_ID', '0' ) );
		$settings['BS_SHOP_STATE']   = null === $state ? '' : (string) $state->get( 'name' );

		return $settings;
	}

	/**
	 * Header and footer data shared by every document.
	 *
	 * @param Configuration $config Store settings.
	 * @param string        $title  Document title.
	 * @param string        $number Document number.
	 * @param string        $date   Document date (MySQL).
	 * @param string        $extra  Text added to the footer, '' for none.
	 * @return array<string,mixed>
	 */
	public static function frame( Configuration $config, string $title, string $number, string $date, string $extra = '' ): array {
		$settings = self::settings( $config );
		$contact  = array_filter(
			array(
				'' !== $settings['BS_SHOP_PHONE'] ? __( 'Phone', 'bs-store' ) . ': ' . $settings['BS_SHOP_PHONE'] : '',
				'' !== $settings['BS_SHOP_FAX'] ? __( 'Fax', 'bs-store' ) . ': ' . $settings['BS_SHOP_FAX'] : '',
				$settings['BS_SHOP_EMAIL'],
			)
		);

		return array(
			'title'  => $title,
			'number' => $number,
			'date'   => self::date( $date ),
			'logo'   => self::logo( $config ),
			'brand'  => (string) get_bloginfo( 'name' ),
			'accent' => self::accent( (string) get_theme_mod( 'bs_email_accent_color', self::DEFAULT_ACCENT ) ),
			'tint'   => self::tint( self::accent( (string) get_theme_mod( 'bs_email_accent_color', self::DEFAULT_ACCENT ) ), 0.15 ),
			'shop'   => self::shop_lines( $settings ),
			'footer' => array_values(
				array_filter(
					array(
						implode( ', ', self::shop_lines( $settings ) ),
						implode( ' | ', $contact ),
						str_replace( array( "\r", "\n" ), ' ', $settings['BS_SHOP_DETAILS'] ),
						str_replace( array( "\r", "\n" ), ' ', $extra ),
					)
				)
			),
		);
	}

	/**
	 * Order facts most documents print: reference, date, carrier, payment, addresses.
	 *
	 * @param Order $order Order.
	 * @return array{meta:array<string,string>,delivery_address:string[],invoice_address:string[]}
	 */
	public static function order_block( Order $order ): array {
		$carrier = (int) $order->get( 'id_carrier' ) > 0 ? Carrier::find( (int) $order->get( 'id_carrier' ) ) : null;
		$invoice = Address::find( (int) $order->get( 'id_address_invoice' ) );
		$meta    = array(
			__( 'Order reference', 'bs-store' ) => (string) $order->get( 'reference' ),
			__( 'Order date', 'bs-store' )      => self::date( (string) $order->get( 'date_add' ) ),
			__( 'Payment', 'bs-store' )         => (string) $order->get( 'payment' ),
		);
		if ( null !== $carrier ) {
			$meta[ __( 'Carrier', 'bs-store' ) ] = (string) $carrier->get( 'name' );
		}
		if ( null !== $invoice && '' !== (string) $invoice->get( 'vat_number' ) ) {
			$meta[ __( 'VAT number', 'bs-store' ) ] = (string) $invoice->get( 'vat_number' );
		}

		return array(
			'meta'             => $meta,
			'delivery_address' => OrderPresenter::address_lines( Address::find( (int) $order->get( 'id_address_delivery' ) ) ),
			'invoice_address'  => OrderPresenter::address_lines( $invoice ),
		);
	}

	/**
	 * Lines of an order as arrays of their columns, with the product image path when asked.
	 *
	 * @param Order $order  Order.
	 * @param bool  $images Add 'image': path of a PNG/JPEG thumbnail of the product, '' for none.
	 * @return array<int,array<string,mixed>> By id_order_detail.
	 */
	public static function details( Order $order, bool $images ): array {
		global $wpdb;
		$products = $images ? new ProductRepository( $wpdb ) : null;
		$details  = array();
		foreach ( OrderDetail::paginate(
			array(
				'where'    => array( 'id_order' => $order->id() ),
				'per_page' => 1000,
			)
		)['rows'] as $detail ) {
			$row = array();
			foreach ( array_keys( OrderDetail::definition()['fields'] ) as $column ) {
				$row[ $column ] = $detail->get( $column );
			}
			$row['image']             = null === $products ? '' : self::image_path( $products->cover_attachment_id( (int) $detail->get( 'product_id' ) ) );
			$details[ $detail->id() ] = $row;
		}

		return $details;
	}

	/**
	 * Formats amounts in the order's currency.
	 *
	 * @param Order $order Order.
	 */
	public static function money( Order $order ): Closure {
		$currency = (int) $order->get( 'id_currency' );

		return static fn( float $amount ): string => OrderPresenter::money( $amount, $currency );
	}

	/**
	 * A tax rate as printed: "20 %", "9.5 %".
	 *
	 * @param float $rate Rate in percent.
	 */
	public static function rate( float $rate ): string {
		return rtrim( rtrim( number_format( $rate, 3, '.', '' ), '0' ), '.' ) . ' %';
	}

	/**
	 * A MySQL date in the site's date format, '' for none.
	 *
	 * @param string $date MySQL date.
	 */
	public static function date( string $date ): string {
		return '' === $date || str_starts_with( $date, '0000-00-00' ) ? '' : (string) mysql2date( (string) get_option( 'date_format', 'Y-m-d' ), $date );
	}

	/**
	 * File of the logo: BS_PDF_LOGO, else the theme's logo (converted to PNG when TCPDF cannot read it); '' when there is none.
	 *
	 * @param Configuration $config Store settings.
	 */
	private static function logo( Configuration $config ): string {
		$id = (int) $config->get( 'BS_PDF_LOGO', '0' );

		return self::image_path( $id > 0 ? $id : (int) get_theme_mod( 'custom_logo', 0 ), false );
	}

	/**
	 * Local file of an image attachment (its thumbnail when asked), '' when TCPDF cannot read it.
	 *
	 * @param int  $id_attachment Attachment.
	 * @param bool $thumbnail     Prefer the thumbnail size.
	 */
	private static function image_path( int $id_attachment, bool $thumbnail = true ): string {
		$type = $id_attachment > 0 ? (string) get_post_mime_type( $id_attachment ) : '';
		if ( ! str_starts_with( $type, 'image/' ) || 'image/svg+xml' === $type ) {
			return '';
		}
		$file = (string) get_attached_file( $id_attachment );
		// The store's "cart" type (its JPEG/PNG copy when one is kept); WordPress' thumbnail when not made yet.
		$small = $thumbnail ? image_get_intermediate_size( $id_attachment, 'bs-store-cart' ) : false;
		$small = $thumbnail && ! is_array( $small ) ? image_get_intermediate_size( $id_attachment, 'thumbnail' ) : $small;
		if ( is_array( $small ) && ! empty( $small['file'] ) ) {
			$file = dirname( $file ) . '/' . $small['file'];
		}
		if ( '' === $file || ! is_readable( $file ) ) {
			return '';
		}

		return in_array( $type, self::IMAGE_TYPES, true ) ? $file : self::as_png( $file, $id_attachment );
	}

	/**
	 * A PNG copy of an image TCPDF cannot read (AVIF, WebP, GIF), kept in the private uploads folder and made again
	 * when the original changes; '' when the server cannot convert it (logged).
	 *
	 * @param string $file          Original file.
	 * @param int    $id_attachment Attachment, for the copy's name.
	 */
	private static function as_png( string $file, int $id_attachment ): string {
		$folder = wp_upload_dir()['basedir'] . '/bs-store-private/pdf';
		$copy   = $folder . '/' . $id_attachment . '-' . md5( $file . '|' . (string) filemtime( $file ) ) . '.png';
		if ( is_readable( $copy ) ) {
			return $copy;
		}
		$editor = wp_get_image_editor( $file );
		if ( is_wp_error( $editor ) || ! wp_mkdir_p( $folder ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a missing image must leave a trace.
			error_log( '[bs-store] The PDF cannot use image ' . $id_attachment . ': ' . ( is_wp_error( $editor ) ? $editor->get_error_message() : 'the folder ' . $folder . ' cannot be created' ) );
			return '';
		}
		$editor->resize( 400, 400 );
		$saved = $editor->save( $copy, 'image/png' );
		if ( is_wp_error( $saved ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a missing image must leave a trace.
			error_log( '[bs-store] Converting image ' . $id_attachment . ' for a PDF failed: ' . $saved->get_error_message() );
			return '';
		}

		return (string) $saved['path'];
	}
}
