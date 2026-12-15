<?php
/**
 * "My account" inside the theme's profile page: the store's sections and its personal-information fields.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Controller;

use BlazingSun\Store\Service\AccountProfilePaths;
use BlazingSun\Store\Service\Configuration;

/**
 * Registered only while the store is switched on (with CheckoutController), so a store that is off adds nothing.
 * Theme hooks: bs_profile_sections (sections and their panels), bs_profile_details (fields in "Personal information").
 * Pages store extensions add to the bs_store_account_menu filter (My bookings, My shop) become link sections.
 * The panels are the store's own account pages (CheckoutController::account_panel()), with the same ownership checks.
 */
final class ProfileController {

	/** Menu position of the first store extension entry. */
	private const EXTENSION_POSITION = 80;

	/**
	 * Constructor.
	 *
	 * @param CheckoutController $account Account pages.
	 * @param Configuration      $config  Store settings.
	 */
	public function __construct(
		private readonly CheckoutController $account,
		private readonly Configuration $config
	) {}

	/**
	 * Hooks into the theme.
	 */
	public function register(): void {
		add_filter( 'bs_profile_sections', array( $this, 'sections' ) );
		add_filter( 'bs_profile_details', array( $this, 'details' ) );
	}

	/**
	 * Filter bs_profile_sections: orders, addresses, credit slips, returns (when enabled), vouchers, and the pages
	 * of store extensions. Nothing for a visitor without a store account.
	 *
	 * @param mixed $sections Sections so far.
	 * @return array<int,array<string,mixed>>
	 */
	public function sections( $sections ): array {
		$sections = is_array( $sections ) ? $sections : array();
		$counts   = $this->account->account_counts();
		if ( null === $counts ) {
			return $sections;
		}
		foreach ( AccountProfilePaths::SECTIONS as $id => [ , $icon, $position ] ) {
			if ( 'returns' === $id && '1' !== $this->config->get( 'BS_ORDER_RETURN', '0' ) ) {
				continue;
			}
			$sections[] = array(
				'id'       => $id,
				'label'    => $this->label( $id ),
				'icon'     => $icon,
				'position' => $position,
				'count'    => $counts[ $id ] ?? null,
				'render'   => fn( array $rest ): ?array => $this->panel( $id, $rest ),
			);
		}

		return array_merge( $sections, $this->extension_links() );
	}

	/**
	 * Filter bs_profile_details: the store's personal information (title, date of birth, newsletter, offers, company
	 * fields in B2B mode) below the profile's own name, email and password fields.
	 *
	 * @param mixed $html HTML so far.
	 */
	public function details( $html ): string {
		$panel = $this->account->account_panel( 'account_identity' );

		return (string) $html . ( null === $panel ? '' : '<h3 class="bs-af-st">' . esc_html__( 'Shop details', 'bs-store' ) . '</h3>' . $panel['html'] );
	}

	/**
	 * Panel of a profile path in a store section; null when the path is not a store page.
	 *
	 * @param string            $id   Section.
	 * @param array<int,string> $rest Path after the section.
	 * @return array{title:string,html:string}|null
	 */
	private function panel( string $id, array $rest ): ?array {
		$route = AccountProfilePaths::from_profile( $id, $rest );

		return null === $route ? null : $this->account->account_panel( $route[0], $route[1], $route[2] );
	}

	/**
	 * Entries store extensions add to the store's account menu, as links.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function extension_links(): array {
		/** This filter is documented in src/Service/AccountPages.php; called with no entries, only the extensions' come back. */
		$items = (array) apply_filters( 'bs_store_account_menu', array(), '' );
		$links = array();
		foreach ( array_values( $items ) as $index => $item ) {
			if ( ! is_array( $item ) || ! is_string( $item['label'] ?? null ) || ! is_string( $item['url'] ?? null ) ) {
				continue;
			}
			$links[] = array(
				'id'       => 'store-link-' . $index,
				'label'    => $item['label'],
				'url'      => $item['url'],
				'icon'     => is_string( $item['icon'] ?? null ) ? $item['icon'] : 'link',
				'position' => self::EXTENSION_POSITION + $index,
			);
		}

		return $links;
	}

	/**
	 * Menu and tile text of a store section.
	 *
	 * @param string $id Section.
	 */
	private function label( string $id ): string {
		return match ( $id ) {
			'orders'       => __( 'Order history', 'bs-store' ),
			'addresses'    => __( 'My addresses', 'bs-store' ),
			'credit-slips' => __( 'Credit slips', 'bs-store' ),
			'returns'      => __( 'Merchandise returns', 'bs-store' ),
			default        => __( 'My vouchers', 'bs-store' ),
		};
	}
}
