<?php
/**
 * Emails about orders: confirmation, new-order notice for the shop, status changes, credit slips, returns, messages.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\CartRule;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderReturn;
use BlazingSun\Store\Model\OrderSlip;
use BlazingSun\Store\Model\OrderState;
use Closure;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Sent with wp_mail as HTML (templates/email/layout.php) with a plain-text alternative made from the same data.
 * The theme's block-editor email templates are not used: their placeholders are filled as escaped text, and an
 * order email needs a product table. A failed send is logged and reported as false; it never stops an order.
 */
final class OrderMailer {

	/**
	 * Constructor.
	 *
	 * @param Configuration $config       Store settings (shop name and email).
	 * @param string        $template     Absolute path of templates/email/layout.php.
	 * @param Closure       $instructions fn( Order ): array{text:string,details:array<string,string>} — payment instructions.
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly string $template,
		private readonly Closure $instructions
	) {}

	/**
	 * Order confirmation for the customer, with what to do to pay.
	 *
	 * @param Order $order Order.
	 */
	public function confirmation( Order $order ): bool {
		$view = OrderPresenter::present( $order );
		$pay  = ( $this->instructions )( $order );

		return $this->send(
			$view['customer_email'],
			/* translators: %s: order reference. */
			sprintf( __( 'Order confirmation %s', 'bs-store' ), $view['reference'] ),
			array(
				/* translators: %s: customer name. */
				'heading'    => sprintf( __( 'Thank you for your order, %s', 'bs-store' ), $view['customer_name'] ),
				'paragraphs' => array_values( array_filter( array( __( 'We have received your order. Here is a summary.', 'bs-store' ), $pay['text'] ) ) ),
				'details'    => $pay['details'],
				'order'      => $view,
			)
		);
	}

	/**
	 * New-order notice for the shop (BS_SHOP_EMAIL, else the site's admin email).
	 *
	 * @param Order $order Order.
	 */
	public function shop_notice( Order $order ): bool {
		$view = OrderPresenter::present( $order );

		return $this->send(
			$this->shop_email(),
			/* translators: 1: order reference, 2: customer name. */
			sprintf( __( 'New order %1$s from %2$s', 'bs-store' ), $view['reference'], $view['customer_name'] ),
			array(
				/* translators: %s: order reference. */
				'heading'    => sprintf( __( 'New order %s', 'bs-store' ), $view['reference'] ),
				'paragraphs' => array(
					/* translators: 1: customer name, 2: customer email, 3: payment method, 4: order status. */
					sprintf( __( 'Customer: %1$s (%2$s). Payment: %3$s. Status: %4$s.', 'bs-store' ), $view['customer_name'], $view['customer_email'], $view['payment'], $view['state'] ),
				),
				'order'      => $view,
			)
		);
	}

	/**
	 * Email of an order status (its template), for the customer.
	 *
	 * @param Order      $order Order.
	 * @param OrderState $state New status.
	 */
	public function state( Order $order, OrderState $state ): bool {
		$view    = OrderPresenter::present( $order );
		$text    = self::state_text( (string) $state->get( 'template' ), $view['reference'], (string) $state->get( 'name' ) );
		$subject = '' !== trim( (string) $state->get( 'email_subject' ) ) ? (string) $state->get( 'email_subject' ) : $text['subject'];
		$data    = array(
			'heading'    => $subject,
			'paragraphs' => array( $text['text'] ),
			'order'      => in_array( $state->get( 'template' ), array( 'payment', 'bankwire', 'cashondelivery', 'store_payment' ), true ) ? $view : null,
		);
		if ( in_array( $state->get( 'template' ), array( 'bankwire', 'cashondelivery', 'store_payment' ), true ) ) {
			$pay                  = ( $this->instructions )( $order );
			$data['paragraphs'][] = $pay['text'];
			$data['details']      = $pay['details'];
		}
		if ( 'shipped' === $state->get( 'template' ) && '' !== $view['tracking_number'] ) {
			$data['details'] = array( __( 'Tracking number', 'bs-store' ) => $view['tracking_number'] );
			$data['link']    = '' === $view['tracking_url'] ? null : array(
				'url'   => $view['tracking_url'],
				'label' => __( 'Track your parcel', 'bs-store' ),
			);
		}

		return $this->send( $view['customer_email'], $subject, $data );
	}

	/**
	 * Credit slip for the customer.
	 *
	 * @param Order     $order   Order.
	 * @param OrderSlip $slip    Credit slip.
	 * @param string    $voucher Code of the voucher made for the amount, '' for none.
	 */
	public function credit_slip( Order $order, OrderSlip $slip, string $voucher ): bool {
		$view    = OrderPresenter::present( $order );
		$amount  = OrderPresenter::money( (float) $slip->get( 'amount' ) + (float) $slip->get( 'shipping_cost_amount' ), (int) $order->get( 'id_currency' ) );
		$details = array(
			__( 'Credit slip', 'bs-store' ) => '#' . $slip->id(),
			__( 'Amount', 'bs-store' )      => $amount,
		);
		if ( '' !== $voucher ) {
			$details[ __( 'Voucher code', 'bs-store' ) ] = $voucher;
		}

		return $this->send(
			$view['customer_email'],
			/* translators: %s: order reference. */
			sprintf( __( 'Credit slip for order %s', 'bs-store' ), $view['reference'] ),
			array(
				/* translators: %s: order reference. */
				'heading'    => sprintf( __( 'Credit slip for order %s', 'bs-store' ), $view['reference'] ),
				'paragraphs' => array( '' !== $voucher ? __( 'We made a credit slip for your order. Its amount is available as a voucher: enter the code at checkout on your next order.', 'bs-store' ) : __( 'We made a credit slip for your order. The amount will be paid back to you.', 'bs-store' ) ),
				'details'    => $details,
			)
		);
	}

	/**
	 * New voucher for the rest of a partly used one, for the customer (thirty bees' voucher email).
	 *
	 * @param Order    $order   Order that used the voucher.
	 * @param CartRule $voucher The new voucher.
	 */
	public function voucher( Order $order, CartRule $voucher ): bool {
		$view = OrderPresenter::present( $order );

		return $this->send(
			$view['customer_email'],
			/* translators: %s: order reference. */
			sprintf( __( 'New voucher for your order %s', 'bs-store' ), $view['reference'] ),
			array(
				/* translators: %s: customer name. */
				'heading'    => sprintf( __( 'Hello %s', 'bs-store' ), $view['customer_name'] ),
				/* translators: %s: order reference. */
				'paragraphs' => array( sprintf( __( 'Your order %s did not use the whole value of your voucher, so we made a new voucher for the rest. Enter its code at checkout on your next order.', 'bs-store' ), $view['reference'] ) ),
				'details'    => array(
					__( 'Voucher code', 'bs-store' ) => (string) $voucher->get( 'code' ),
					__( 'Amount', 'bs-store' )       => OrderPresenter::money( (float) $voucher->get( 'reduction_amount' ), (int) $voucher->get( 'reduction_currency' ) ),
				),
			)
		);
	}

	/**
	 * "Package in transit": the tracking number of the parcel, for the customer (thirty bees' in_transit email).
	 *
	 * @param Order $order Order (with its tracking number saved).
	 */
	public function in_transit( Order $order ): bool {
		$view = OrderPresenter::present( $order );

		return $this->send(
			$view['customer_email'],
			/* translators: %s: order reference. */
			sprintf( __( 'Your parcel for order %s is in transit', 'bs-store' ), $view['reference'] ),
			array(
				/* translators: %s: order reference. */
				'heading'    => sprintf( __( 'Your parcel for order %s is in transit', 'bs-store' ), $view['reference'] ),
				'paragraphs' => array( __( 'Your parcel has been handed to the carrier. You can follow it with the tracking number below.', 'bs-store' ) ),
				'details'    => array(
					__( 'Carrier', 'bs-store' )         => $view['carrier'],
					__( 'Tracking number', 'bs-store' ) => $view['tracking_number'],
				),
				'link'       => '' === $view['tracking_url'] ? null : array(
					'url'   => $view['tracking_url'],
					'label' => __( 'Track your parcel', 'bs-store' ),
				),
			)
		);
	}

	/**
	 * New status of a merchandise return, for the customer.
	 *
	 * @param Order       $order      Order.
	 * @param OrderReturn $order_return Return.
	 * @param string      $state_name Name of the return status.
	 */
	public function return_state( Order $order, OrderReturn $order_return, string $state_name ): bool {
		$view = OrderPresenter::present( $order );

		return $this->send(
			$view['customer_email'],
			/* translators: %s: order reference. */
			sprintf( __( 'Your return for order %s', 'bs-store' ), $view['reference'] ),
			array(
				/* translators: %s: order reference. */
				'heading'    => sprintf( __( 'Your return for order %s', 'bs-store' ), $view['reference'] ),
				/* translators: 1: return number, 2: status. */
				'paragraphs' => array( sprintf( __( 'Your return request #%1$d is now: %2$s.', 'bs-store' ), $order_return->id(), $state_name ) ),
			)
		);
	}

	/**
	 * A message of the shop about an order, for the customer; or a customer message, for the shop.
	 *
	 * @param Order    $order       Order.
	 * @param string   $message     Message, plain text.
	 * @param bool     $to_customer True: from the shop to the customer.
	 * @param string[] $headers     Extra mail headers (Reply-To).
	 * @param string   $shop_to     Address of the contact handling order messages ('' = the shop email).
	 */
	public function message( Order $order, string $message, bool $to_customer, array $headers = array(), string $shop_to = '' ): bool {
		$view = OrderPresenter::present( $order );
		/* translators: %s: order reference. */
		$subject = $to_customer ? sprintf( __( 'A message about your order %s', 'bs-store' ), $view['reference'] ) : sprintf( __( 'Customer message about order %s', 'bs-store' ), $view['reference'] );

		return $this->send(
			$to_customer ? $view['customer_email'] : ( is_email( $shop_to ) ? $shop_to : $this->shop_email() ),
			$subject,
			array(
				'heading'    => $subject,
				'paragraphs' => array( $message ),
			),
			$headers
		);
	}

	/**
	 * Subject and text of a status email by its template.
	 *
	 * @param string $template   Template of the status.
	 * @param string $reference  Order reference.
	 * @param string $state_name Status name.
	 * @return array{subject:string,text:string}
	 */
	public static function state_text( string $template, string $reference, string $state_name ): array {
		$texts = array(
			/* translators: %s: order reference. */
			'payment'        => array( __( 'Payment accepted for order %s', 'bs-store' ), __( 'We have received your payment. We are now preparing your order.', 'bs-store' ) ),
			/* translators: %s: order reference. */
			'preparation'    => array( __( 'Order %s is being prepared', 'bs-store' ), __( 'We are preparing your order for shipping.', 'bs-store' ) ),
			/* translators: %s: order reference. */
			'shipped'        => array( __( 'Order %s is on its way', 'bs-store' ), __( 'Your order has been shipped.', 'bs-store' ) ),
			/* translators: %s: order reference. */
			'delivered'      => array( __( 'Order %s was delivered', 'bs-store' ), __( 'Your order was delivered. Thank you for shopping with us.', 'bs-store' ) ),
			/* translators: %s: order reference. */
			'order_canceled' => array( __( 'Order %s was cancelled', 'bs-store' ), __( 'Your order was cancelled. If you already paid for it, we will pay the money back.', 'bs-store' ) ),
			/* translators: %s: order reference. */
			'refund'         => array( __( 'Order %s was refunded', 'bs-store' ), __( 'We have refunded your order.', 'bs-store' ) ),
			/* translators: %s: order reference. */
			'payment_error'  => array( __( 'Payment problem with order %s', 'bs-store' ), __( 'There was a problem with the payment of your order. Please contact us so we can sort it out.', 'bs-store' ) ),
			/* translators: %s: order reference. */
			'outofstock'     => array( __( 'Order %s: a product is out of stock', 'bs-store' ), __( 'A product of your order is out of stock at the moment. We will send your order as soon as it is back.', 'bs-store' ) ),
			/* translators: %s: order reference. */
			'bankwire'       => array( __( 'Order %s: waiting for your bank wire', 'bs-store' ), __( 'We are waiting for your bank wire. We send your order as soon as the money arrives.', 'bs-store' ) ),
			/* translators: %s: order reference. */
			'cashondelivery' => array( __( 'Order %s: pay the courier on delivery', 'bs-store' ), __( 'Your order will be paid in cash to the courier on delivery.', 'bs-store' ) ),
			/* translators: %s: order reference. */
			'store_payment'  => array( __( 'Order %s: pay at the store', 'bs-store' ), __( 'Your order will be paid at the store when you collect it.', 'bs-store' ) ),
		);
		if ( isset( $texts[ $template ] ) ) {
			return array(
				'subject' => sprintf( $texts[ $template ][0], $reference ),
				'text'    => $texts[ $template ][1],
			);
		}

		return array(
			/* translators: 1: order reference, 2: status name. */
			'subject' => sprintf( __( 'Order %1$s: %2$s', 'bs-store' ), $reference, $state_name ),
			/* translators: %s: status name. */
			'text'    => sprintf( __( 'The status of your order is now: %s.', 'bs-store' ), $state_name ),
		);
	}

	/**
	 * Plain-text version of an email.
	 *
	 * @param array<string,mixed> $data Same data as the HTML template.
	 */
	public static function text( array $data ): string {
		$lines = array( (string) $data['heading'], '' );
		foreach ( $data['paragraphs'] as $paragraph ) {
			$lines[] = (string) $paragraph;
			$lines[] = '';
		}
		foreach ( $data['details'] as $label => $value ) {
			$lines[] = $label . ': ' . str_replace( "\n", "\n    ", (string) $value );
		}
		if ( null !== $data['link'] ) {
			$lines[] = $data['link']['label'] . ': ' . $data['link']['url'];
		}
		$order = $data['order'];
		if ( null !== $order ) {
			$lines[] = '';
			/* translators: 1: order reference, 2: order date. */
			$lines[] = sprintf( __( 'Order %1$s of %2$s', 'bs-store' ), $order['reference'], $order['date'] );
			foreach ( $order['lines'] as $line ) {
				$lines[] = sprintf( '%s × %s — %s', $line['quantity'], $line['name'], $line['total'] );
			}
			foreach ( $order['totals'] as $label => $value ) {
				$lines[] = $label . ': ' . $value;
			}
			$lines[] = '';
			$lines[] = __( 'Delivery address', 'bs-store' ) . ': ' . implode( ', ', $order['delivery_address'] );
			$lines[] = __( 'Invoice address', 'bs-store' ) . ': ' . implode( ', ', $order['invoice_address'] );
			$lines[] = __( 'Payment', 'bs-store' ) . ': ' . $order['payment'];
		}

		return trim( implode( "\n", $lines ) ) . "\n";
	}

	/**
	 * Renders and sends one email.
	 *
	 * @param string              $to      Recipient.
	 * @param string              $subject Subject.
	 * @param array<string,mixed> $data    heading, paragraphs, details?, link?, order?.
	 * @param string[]            $headers Extra headers.
	 */
	private function send( string $to, string $subject, array $data, array $headers = array() ): bool {
		if ( ! is_email( $to ) ) {
			self::log( 'No valid address for the email "' . $subject . '".' );
			return false;
		}
		$data = $data + array(
			'details' => array(),
			'link'    => null,
			'order'   => null,
		);
		$shop = (string) $this->config->get( 'BS_SHOP_NAME', (string) get_bloginfo( 'name' ) );
		$html = $this->render(
			$data + array(
				'shop' => $shop,
				'logo' => $this->logo_url(),
			)
		);
		$text = self::text( $data );
		// The text version rides along as PHPMailer's AltBody, set only for this one email.
		$alt = static function ( PHPMailer $mailer ) use ( $text ): void {
			$mailer->AltBody = $text; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		};
		add_action( 'phpmailer_init', $alt );
		$sent = wp_mail( $to, '[' . $shop . '] ' . $subject, $html, array_merge( array( 'Content-Type: text/html; charset=UTF-8' ), $headers ) );
		remove_action( 'phpmailer_init', $alt );
		if ( ! $sent ) {
			self::log( 'Sending the email "' . $subject . '" failed.' );
		}

		return $sent;
	}

	/**
	 * HTML of an email.
	 *
	 * @param array<string,mixed> $bs_store Template data.
	 */
	private function render( array $bs_store ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- read by the template.
		ob_start();
		require $this->template;

		return (string) ob_get_clean();
	}

	/**
	 * Logo at the top of store emails (BS_LOGO_MAIL); '' for none, then the shop name is shown. No fallback to the
	 * site logo: the email header is dark and a site logo is usually drawn for a light header.
	 */
	private function logo_url(): string {
		$id  = (int) $this->config->get( 'BS_LOGO_MAIL', '0' );
		$url = $id > 0 ? wp_get_attachment_image_url( $id, 'medium' ) : false;

		return is_string( $url ) ? $url : '';
	}

	/**
	 * Where the shop receives its emails.
	 */
	private function shop_email(): string {
		$email = (string) $this->config->get( 'BS_SHOP_EMAIL', '' );

		return is_email( $email ) ? $email : (string) get_option( 'admin_email' );
	}

	/**
	 * Leaves a trace.
	 *
	 * @param string $message What went wrong.
	 */
	private static function log( string $message ): void {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed email must leave a trace.
		error_log( '[bs-store] ' . $message );
	}
}
