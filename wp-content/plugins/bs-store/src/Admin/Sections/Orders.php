<?php
/**
 * Orders menu: orders, invoices, delivery slips, credit slips, merchandise returns, their options, order statuses, return statuses and predefined order messages.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Sections;

use BlazingSun\Store\Admin\CrudScreen;
use BlazingSun\Store\Admin\CustomScreen;
use BlazingSun\Store\Admin\Pages\CreditSlipsPage;
use BlazingSun\Store\Admin\Pages\DeliverySlipsPage;
use BlazingSun\Store\Admin\Pages\InvoicesPage;
use BlazingSun\Store\Admin\Pages\OrdersPage;
use BlazingSun\Store\Admin\Pages\ReturnsPage;
use BlazingSun\Store\Admin\SettingsScreen;
use BlazingSun\Store\Model\OrderMessage;
use BlazingSun\Store\Model\OrderReturnState;
use BlazingSun\Store\Model\OrderState;

/**
 * Orders section.
 */
final class Orders {

	/**
	 * Section description.
	 *
	 * @return array{title:string,icon:string,position:int,screens:array<int,CrudScreen|SettingsScreen|CustomScreen>}
	 */
	public static function section(): array {
		return array(
			'title'    => __( 'Orders', 'bs-store' ),
			'icon'     => 'dashicons-cart',
			'position' => 20,
			'screens'  => array(
				new CustomScreen( OrdersPage::SLUG, __( 'Orders', 'bs-store' ), OrdersPage::class ),
				new CustomScreen( InvoicesPage::SLUG, __( 'Invoices', 'bs-store' ), InvoicesPage::class ),
				new CustomScreen( DeliverySlipsPage::SLUG, __( 'Delivery Slips', 'bs-store' ), DeliverySlipsPage::class ),
				new CustomScreen( CreditSlipsPage::SLUG, __( 'Credit Slips', 'bs-store' ), CreditSlipsPage::class ),
				new CustomScreen( ReturnsPage::SLUG, __( 'Merchandise Returns', 'bs-store' ), ReturnsPage::class ),
				self::document_options(),
				self::statuses(),
				self::return_statuses(),
				self::messages(),
			),
		);
	}

	/**
	 * Options of invoices, delivery slips, credit slips and merchandise returns.
	 */
	private static function document_options(): SettingsScreen {
		$field = static fn( string $type, string $label, string $help = '' ): array => array(
			'label' => $label,
			'type'  => $type,
		) + ( '' !== $help ? array( 'help' => $help ) : array() );

		return new SettingsScreen(
			'bs-store-document-options',
			__( 'Document Options', 'bs-store' ),
			array(
				'BS_INVOICE'                 => $field( 'switch', __( 'Make invoices', 'bs-store' ), __( 'An order gets its invoice when it reaches a status that allows invoices.', 'bs-store' ) ),
				'BS_INVOICE_PREFIX'          => $field( 'text', __( 'Invoice number prefix', 'bs-store' ), __( 'Printed before the number, for example #IN.', 'bs-store' ) ),
				'BS_INVOICE_START_NUMBER'    => $field( 'number', __( 'Next invoice number', 'bs-store' ), __( 'The next invoice gets this number when it is higher than the last one used. 0 to just count on.', 'bs-store' ) ),
				'BS_INVOICE_LEGAL_FREE_TEXT' => $field( 'textarea', __( 'Legal text on invoices', 'bs-store' ), __( 'For example the VAT exemption article or the court of registration.', 'bs-store' ) ),
				'BS_INVOICE_FREE_TEXT'       => $field( 'textarea', __( 'Footer text on invoices', 'bs-store' ) ),
				'BS_PDF_IMG_INVOICE'         => $field( 'switch', __( 'Show product images on invoices', 'bs-store' ) ),
				'BS_PDF_LOGO'                => $field( 'media', __( 'Logo on documents', 'bs-store' ), __( 'PNG or JPEG. Leave empty to use the site logo.', 'bs-store' ) ),
				'BS_DELIVERY_PREFIX'         => $field( 'text', __( 'Delivery slip number prefix', 'bs-store' ), __( 'For example #DE.', 'bs-store' ) ),
				'BS_DELIVERY_NUMBER'         => $field( 'number', __( 'Next delivery slip number', 'bs-store' ), __( 'Used when it is higher than the last one used. 0 to just count on.', 'bs-store' ) ),
				'BS_PDF_IMG_DELIVERY'        => $field( 'switch', __( 'Show product images on delivery slips', 'bs-store' ) ),
				'BS_CREDIT_SLIP_PREFIX'      => $field( 'text', __( 'Credit slip number prefix', 'bs-store' ), __( 'For example #CS.', 'bs-store' ) ),
				'BS_ORDER_RETURN'            => $field( 'switch', __( 'Customers can ask to return products', 'bs-store' ) ),
				'BS_ORDER_RETURN_NB_DAYS'    => $field( 'number', __( 'Days to ask for a return', 'bs-store' ), __( 'Counted from the day the order was delivered.', 'bs-store' ) ),
				'BS_RETURN_PREFIX'           => $field( 'text', __( 'Return number prefix', 'bs-store' ), __( 'For example #RE.', 'bs-store' ) ),
			)
		);
	}

	/**
	 * Order statuses.
	 */
	private static function statuses(): CrudScreen {
		$flags  = array(
			'logable'      => __( 'Count the order as validated (sales statistics, customer history)', 'bs-store' ),
			'invoice'      => __( 'Allow the customer to download the invoice', 'bs-store' ),
			'hidden'       => __( 'Hide this status from the customer', 'bs-store' ),
			'send_email'   => __( 'Send an email to the customer when the order gets this status', 'bs-store' ),
			'pdf_invoice'  => __( 'Attach the invoice PDF to the email', 'bs-store' ),
			'pdf_delivery' => __( 'Attach the delivery slip PDF to the email', 'bs-store' ),
			'shipped'      => __( 'The order is shipped', 'bs-store' ),
			'paid'         => __( 'The order is paid', 'bs-store' ),
			'delivery'     => __( 'Show the delivery slip', 'bs-store' ),
		);
		$fields = array(
			'name'  => array(
				'label' => __( 'Status name', 'bs-store' ),
				'type'  => 'text',
				'help'  => __( 'Shown to the customer, for example "Waiting for the courier".', 'bs-store' ),
				'badge' => 'color',
			),
			'color' => array(
				'label' => __( 'Colour', 'bs-store' ),
				'type'  => 'color',
				'help'  => __( 'Colour of the status label in the order list and on the order page.', 'bs-store' ),
			),
		);
		foreach ( $flags as $field => $label ) {
			$fields[ $field ] = array(
				'label' => $label,
				'type'  => 'switch',
			);
		}
		$fields['template']      = array(
			'label' => __( 'Email template', 'bs-store' ),
			'type'  => 'text',
			'help'  => __( 'Name of the email sent with this status, for example payment. Leave empty for none.', 'bs-store' ),
		);
		$fields['email_subject'] = array(
			'label' => __( 'Email subject', 'bs-store' ),
			'type'  => 'text',
			'help'  => __( 'Leave empty to use the default subject of the template.', 'bs-store' ),
		);
		$fields['active']        = array(
			'label' => __( 'Enabled', 'bs-store' ),
			'type'  => 'switch',
		);

		return new CrudScreen(
			'bs-store-statuses',
			__( 'Statuses', 'bs-store' ),
			OrderState::class,
			array(
				'name'       => __( 'Status', 'bs-store' ),
				'send_email' => __( 'Email', 'bs-store' ),
				'paid'       => __( 'Paid', 'bs-store' ),
				'shipped'    => __( 'Shipped', 'bs-store' ),
				'invoice'    => __( 'Invoice', 'bs-store' ),
				'template'   => __( 'Email template', 'bs-store' ),
				'active'     => __( 'Enabled', 'bs-store' ),
			),
			$fields
		);
	}

	/**
	 * Merchandise return statuses.
	 */
	private static function return_statuses(): CrudScreen {
		return new CrudScreen(
			'bs-store-return-statuses',
			__( 'Return Statuses', 'bs-store' ),
			OrderReturnState::class,
			array(
				'name' => __( 'Status', 'bs-store' ),
			),
			array(
				'name'  => array(
					'label' => __( 'Status name', 'bs-store' ),
					'type'  => 'text',
					'badge' => 'color',
				),
				'color' => array(
					'label' => __( 'Colour', 'bs-store' ),
					'type'  => 'color',
				),
			)
		);
	}

	/**
	 * Predefined order messages.
	 */
	private static function messages(): CrudScreen {
		return new CrudScreen(
			'bs-store-order-messages',
			__( 'Order Messages', 'bs-store' ),
			OrderMessage::class,
			array(
				'name'     => __( 'Name', 'bs-store' ),
				'message'  => __( 'Message', 'bs-store' ),
				'date_add' => __( 'Added', 'bs-store' ),
			),
			array(
				'name'    => array(
					'label' => __( 'Name', 'bs-store' ),
					'type'  => 'text',
					'help'  => __( 'Only you see it, to pick the message on an order.', 'bs-store' ),
				),
				'message' => array(
					'label' => __( 'Message', 'bs-store' ),
					'type'  => 'textarea',
					'help'  => __( 'Text sent to the customer. You can still change it on the order before sending.', 'bs-store' ),
				),
			)
		);
	}
}
