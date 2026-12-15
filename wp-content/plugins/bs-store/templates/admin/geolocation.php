<?php
/**
 * Preferences → Geolocation.
 *
 * Expects $bs_store: slug, settings (BS_* => value), countries (Model\Country[]), available (a country source exists),
 * info (CountryDatabase::info() or null), credit (url, text; or null), test (ip, valid, country, reason, decision; or
 * null), address (ip, name, country, reason: what the shop sees for this request; for a private address also private =
 * BS_GEOLOCATION_PRIVATE and public = ip, name, country, reason of this network's public address, or null), preview (previewed IP or null), maxmind
 * (URL of the MaxMind Geolocation screen), notice.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Pages\GeolocationPage;
use BlazingSun\Store\Admin\SwitchField;
use BlazingSun\Store\Service\Geolocation\GeolocationRules;

defined( 'ABSPATH' ) || exit;

$bs_store_set       = $bs_store['settings'];
$bs_store_behaviors = array(
	GeolocationRules::BEHAVIOR_NO_CATALOG => __( 'They cannot see the catalogue', 'bs-store' ),
	GeolocationRules::BEHAVIOR_NO_ORDER   => __( 'They can see the catalogue but cannot order', 'bs-store' ),
	GeolocationRules::BEHAVIOR_ALL        => __( 'They can see the catalogue and order', 'bs-store' ),
);
$bs_store_outcomes  = array(
	GeolocationRules::FULL       => __( 'can use the whole store', 'bs-store' ),
	GeolocationRules::NO_ORDER   => __( 'can see the catalogue but cannot order', 'bs-store' ),
	GeolocationRules::NO_CATALOG => __( 'cannot see the catalogue', 'bs-store' ),
);
$bs_store_private   = array(
	GeolocationRules::PRIVATE_UNKNOWN => __( 'Treat them as visitors whose country cannot be found', 'bs-store' ),
	GeolocationRules::PRIVATE_SKIP    => __( 'Do not limit them', 'bs-store' ),
	GeolocationRules::PRIVATE_PUBLIC  => __( 'Use this network\'s public address', 'bs-store' ),
);
$bs_store_addr      = $bs_store['address'];
$bs_store_test      = $bs_store['test'];
$bs_store_link      = array( 'a' => array( 'href' => array() ) );
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Geolocation', 'bs-store' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>
	<?php if ( ! $bs_store['available'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--warning" role="status">
			<?php
			echo wp_kses(
				sprintf(
					/* translators: %s: address of the MaxMind Geolocation screen. */
					__( 'No country database is installed, so geolocation cannot find any visitor\'s country and does nothing, even when it is switched on. Install the MaxMind database on the <a href="%s">MaxMind Geolocation</a> screen, or download the free DB-IP database below.', 'bs-store' ),
					esc_url( $bs_store['maxmind'] )
				),
				$bs_store_link
			);
			?>
		</div>
	<?php endif; ?>
	<p><?php esc_html_e( 'Geolocation finds the country of each visitor from their IP address. You can limit what visitors from other countries may do, and visitors from the countries you sell to get their own country for prices, taxes and shipping estimates until they enter an address. The rules apply to everyone who visits the shop, logged-in administrators included, as in thirty bees; add an address to the IP whitelist to exempt it. wp-admin is never limited.', 'bs-store' ); ?></p>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Your address and IP test', 'bs-store' ); ?></h2>
		<p class="bs-store-geo-address">
			<?php
			printf(
				/* translators: 1: IP address, 2: country code, or why there is none. */
				esc_html__( 'Your address as the shop sees it: %1$s — %2$s', 'bs-store' ),
				'<strong><code>' . esc_html( '' === $bs_store_addr['ip'] ? '?' : $bs_store_addr['ip'] ) . '</code></strong>',
				'<strong>' . esc_html( $bs_store_addr['country'] ?? GeolocationPage::reason_label( $bs_store_addr['reason'] ) ) . '</strong>'
			);
			?>
		</p>
		<?php if ( 'private' === $bs_store_addr['reason'] ) : ?>
			<p class="bs-store-geo-private">
				<?php
				if ( GeolocationRules::PRIVATE_SKIP === $bs_store_addr['private'] ) {
					esc_html_e( 'Visitors on a private network: not limited, geolocation does not apply to them.', 'bs-store' );
				} elseif ( GeolocationRules::PRIVATE_PUBLIC === $bs_store_addr['private'] && null !== $bs_store_addr['public']['ip'] ) {
					printf(
						/* translators: 1: public IP address of this network, 2: its country, or why there is none. */
						esc_html__( 'Visitors on a private network: using this network\'s public address %1$s — %2$s', 'bs-store' ),
						'<strong><code>' . esc_html( $bs_store_addr['public']['ip'] ) . '</code></strong>',
						'<strong>' . esc_html( $bs_store_addr['public']['name'] ?? GeolocationPage::reason_label( $bs_store_addr['public']['reason'] ) ) . '</strong>'
					);
				} elseif ( GeolocationRules::PRIVATE_PUBLIC === $bs_store_addr['private'] ) {
					esc_html_e( 'Visitors on a private network: this network\'s public address could not be found, so they get what you chose for "Visitors whose country cannot be found".', 'bs-store' );
				} else {
					esc_html_e( 'Visitors on a private network: treated as visitors whose country cannot be found.', 'bs-store' );
				}
				?>
			</p>
			<?php if ( GeolocationRules::PRIVATE_PUBLIC === $bs_store_addr['private'] ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="bs_store_geolocation_lookup">
					<?php wp_nonce_field( $bs_store['slug'] ); ?>
					<p><button type="submit" class="button"><?php esc_html_e( 'Look up again', 'bs-store' ); ?></button></p>
				</form>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'On a copy of the shop running on your own computer or local network, the shop sees a private address that no database can place in a country; "Visitors on a private network" below decides what you get. On the live server it sees each visitor\'s public address. To check what visitors from other countries get, test an address below and preview the shop as that address.', 'bs-store' ); ?></p>
		<?php elseif ( in_array( $bs_store_addr['reason'], array( 'loopback', 'reserved' ), true ) ) : ?>
			<p class="description"><?php esc_html_e( 'On a copy of the shop running on your own computer or local network, the shop sees a private address that no database can place in a country, so your own visits get what you chose for "Visitors whose country cannot be found". On the live server it sees each visitor\'s public address. To check what visitors from other countries get, test an address below and preview the shop as that address.', 'bs-store' ); ?></p>
		<?php endif; ?>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="<?php echo esc_attr( $bs_store['slug'] ); ?>">
			<p class="bs-store-geo-test">
				<label for="bs-store-geo-test"><?php esc_html_e( 'Test an IP address', 'bs-store' ); ?></label>
				<input type="text" id="bs-store-geo-test" name="bs_store_geo_test" class="regular-text code" value="<?php echo esc_attr( $bs_store_test['ip'] ?? '' ); ?>" placeholder="8.8.8.8">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Test', 'bs-store' ); ?></button>
			</p>
		</form>
		<?php if ( null !== $bs_store_test ) : ?>
			<div class="bs-admin-notice bs-admin-notice--info" role="status">
				<?php if ( ! $bs_store_test['valid'] ) : ?>
					<?php esc_html_e( 'This is not an IP address.', 'bs-store' ); ?>
				<?php else : ?>
					<?php
					printf(
						/* translators: 1: IP address, 2: country code or why there is none, 3: what the visitor may do, e.g. "cannot see the catalogue". */
						esc_html__( '%1$s — country: %2$s. With the saved settings this visitor %3$s.', 'bs-store' ),
						esc_html( $bs_store_test['ip'] ),
						esc_html( $bs_store_test['country'] ?? GeolocationPage::reason_label( $bs_store_test['reason'] ) ),
						esc_html( $bs_store_outcomes[ $bs_store_test['decision'] ] )
					);
					?>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<h3><?php esc_html_e( 'Preview the shop as this IP', 'bs-store' ); ?></h3>
		<p id="bs-store-geo-preview-help"><?php esc_html_e( 'Only for you, for one hour: the shop treats your visits as coming from this address and applies the saved rules to you, so you can see what those visitors see. Visitors are not affected. A bar at the bottom of the shop shows the address and a link to stop.', 'bs-store' ); ?></p>
		<?php if ( null !== $bs_store['preview'] ) : ?>
			<p>
				<?php
				printf(
					/* translators: %s: IP address. */
					esc_html__( 'You are previewing the shop as %s.', 'bs-store' ),
					'<code>' . esc_html( $bs_store['preview'] ) . '</code>'
				);
				?>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bs_store_geolocation_preview_stop' ), $bs_store['slug'] ) ); ?>"><?php esc_html_e( 'Stop the preview', 'bs-store' ); ?></a>
			</p>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bs_store_geolocation_preview">
			<?php wp_nonce_field( $bs_store['slug'] ); ?>
			<p class="bs-store-geo-test">
				<label for="bs-store-geo-preview"><?php esc_html_e( 'IP address', 'bs-store' ); ?></label>
				<input type="text" id="bs-store-geo-preview" name="bs_store_geo_preview" class="regular-text code" value="<?php echo esc_attr( $bs_store_test['ip'] ?? $bs_store['preview'] ?? '' ); ?>" placeholder="8.8.8.8" aria-describedby="bs-store-geo-preview-help" required>
				<button type="submit" class="button"><?php esc_html_e( 'Preview the shop', 'bs-store' ); ?></button>
			</p>
		</form>
	</div>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="bs_store_geolocation_save">
		<?php wp_nonce_field( $bs_store['slug'] ); ?>

		<div class="bs-admin-section">
			<h2><?php esc_html_e( 'Geolocation', 'bs-store' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="bs-store-geo-enabled"><?php esc_html_e( 'Use geolocation', 'bs-store' ); ?></label></th>
					<td>
						<?php echo SwitchField::html( 'bs-store-geo-enabled', 'BS_GEOLOCATION_ENABLED', $bs_store_set['BS_GEOLOCATION_ENABLED'], 'bs-store-geo-enabled-help' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SwitchField escapes its markup. ?>
						<p class="description" id="bs-store-geo-enabled-help"><?php esc_html_e( 'While it is on, store pages are not kept in the page cache, because each visitor may see a different page. Store pages load a little slower.', 'bs-store' ); ?></p>
					</td>
				</tr>
			</table>
		</div>

		<div class="bs-admin-section">
			<h2><?php esc_html_e( 'Where the country comes from', 'bs-store' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="bs-store-geo-cloudflare"><?php esc_html_e( 'Country from Cloudflare', 'bs-store' ); ?></label></th>
					<td>
						<?php echo SwitchField::html( 'bs-store-geo-cloudflare', 'BS_GEOLOCATION_CLOUDFLARE', $bs_store_set['BS_GEOLOCATION_CLOUDFLARE'], 'bs-store-geo-cloudflare-help' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SwitchField escapes its markup. ?>
						<p class="description" id="bs-store-geo-cloudflare-help"><?php esc_html_e( 'Uses the country Cloudflare sends with each visit (CF-IPCountry). Switch this on only when your site can be reached through Cloudflare alone: anyone who reaches the server directly can send a false country. When it is off, or Cloudflare does not know the country, the country database below is used.', 'bs-store' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="bs-store-geo-auto"><?php esc_html_e( 'Update the database every month', 'bs-store' ); ?></label></th>
					<td>
						<?php echo SwitchField::html( 'bs-store-geo-auto', 'BS_GEOLOCATION_AUTO_UPDATE', $bs_store_set['BS_GEOLOCATION_AUTO_UPDATE'], 'bs-store-geo-auto-help' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SwitchField escapes its markup. ?>
						<p class="description" id="bs-store-geo-auto-help"><?php esc_html_e( 'Downloads the newest database once the installed one is a month old: from MaxMind when an account ID and licence key are saved on the MaxMind Geolocation screen, otherwise the free DB-IP database. Addresses move between countries over time, so an old database gets slowly less accurate.', 'bs-store' ); ?></p>
					</td>
				</tr>
			</table>
		</div>

		<div class="bs-admin-section">
			<h2><?php esc_html_e( 'Visitors from other countries', 'bs-store' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="bs-store-geo-behavior"><?php esc_html_e( 'Visitors from a country not chosen below', 'bs-store' ); ?></label></th>
					<td>
						<select id="bs-store-geo-behavior" name="BS_GEOLOCATION_BEHAVIOR">
							<?php foreach ( $bs_store_behaviors as $bs_store_value => $bs_store_label ) : ?>
								<option value="<?php echo esc_attr( (string) $bs_store_value ); ?>"<?php selected( $bs_store_set['BS_GEOLOCATION_BEHAVIOR'], $bs_store_value ); ?>><?php echo esc_html( $bs_store_label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Choose "can order" when you use geolocation only to show prices for the visitor\'s country.', 'bs-store' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="bs-store-geo-na"><?php esc_html_e( 'Visitors whose country cannot be found', 'bs-store' ); ?></label></th>
					<td>
						<select id="bs-store-geo-na" name="BS_GEOLOCATION_NA_BEHAVIOR">
							<?php foreach ( array_reverse( $bs_store_behaviors, true ) as $bs_store_value => $bs_store_label ) : ?>
								<option value="<?php echo esc_attr( (string) $bs_store_value ); ?>"<?php selected( $bs_store_set['BS_GEOLOCATION_NA_BEHAVIOR'], $bs_store_value ); ?>><?php echo esc_html( $bs_store_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="bs-store-geo-private"><?php esc_html_e( 'Visitors on a private network (a local copy, or the shop\'s own network)', 'bs-store' ); ?></label></th>
					<td>
						<select id="bs-store-geo-private" name="BS_GEOLOCATION_PRIVATE" aria-describedby="bs-store-geo-private-help">
							<?php foreach ( $bs_store_private as $bs_store_value => $bs_store_label ) : ?>
								<option value="<?php echo esc_attr( $bs_store_value ); ?>"<?php selected( $bs_store_set['BS_GEOLOCATION_PRIVATE'], $bs_store_value ); ?>><?php echo esc_html( $bs_store_label ); ?></option>
							<?php endforeach; ?>
						</select>
						<div class="description" id="bs-store-geo-private-help">
							<p><?php esc_html_e( 'A visitor on the same home or office network as the server, or you on a copy of the shop running on your own computer, has a private address (like 192.168.0.10) that no database can place in a country.', 'bs-store' ); ?></p>
							<p><?php esc_html_e( 'Treat them as visitors whose country cannot be found: they get the choice above. This is what thirty bees does.', 'bs-store' ); ?></p>
							<p><?php esc_html_e( 'Do not limit them: they can use the whole store, whatever the other settings say.', 'bs-store' ); ?></p>
							<p>
								<?php
								printf(
									/* translators: 1: and 2: names of the outside services. */
									esc_html__( 'Use this network\'s public address: the server and these visitors share the same internet connection, so the shop asks an outside service for the connection\'s public address (%1$s, or %2$s when the first does not answer) and uses its country. The address is asked for at most once a day. Meant for local copies and office networks; on a normal hosted shop visitors never have a private address.', 'bs-store' ),
									'<code>api.ipify.org</code>',
									'<code>ifconfig.me</code>'
								);
								?>
							</p>
						</div>
					</td>
				</tr>
			</table>
		</div>

		<div class="bs-admin-section">
			<h2><?php esc_html_e( 'Countries that can use the store', 'bs-store' ); ?></h2>
			<p>
				<button type="button" class="button button-small" data-bs-store-geo-check="all"><?php esc_html_e( 'Select all', 'bs-store' ); ?></button>
				<button type="button" class="button button-small" data-bs-store-geo-check="none"><?php esc_html_e( 'Select none', 'bs-store' ); ?></button>
			</p>
			<fieldset class="bs-store-country-grid" data-bs-store-geo-countries>
				<legend class="screen-reader-text"><?php esc_html_e( 'Countries that can use the store', 'bs-store' ); ?></legend>
				<?php foreach ( $bs_store['countries'] as $bs_store_country ) : ?>
					<?php $bs_store_iso = strtoupper( (string) $bs_store_country->get( 'iso_code' ) ); ?>
					<label>
						<input type="checkbox" name="countries[]" value="<?php echo esc_attr( $bs_store_iso ); ?>"<?php checked( in_array( $bs_store_iso, $bs_store_set['BS_ALLOWED_COUNTRIES'], true ) ); ?>>
						<?php echo esc_html( (string) $bs_store_country->get( 'name' ) . ' (' . $bs_store_iso . ')' ); ?>
					</label>
				<?php endforeach; ?>
			</fieldset>
		</div>

		<div class="bs-admin-section">
			<h2><?php esc_html_e( 'IP addresses always allowed', 'bs-store' ); ?></h2>
			<p id="bs-store-geo-whitelist-help"><?php esc_html_e( 'Visitors from these addresses can always use the whole store, whatever their country, e.g. search engine robots so they keep indexing your shop. One per line: the start of an address in whole numbers (66.249.64 covers 66.249.64.0 to 66.249.64.255), a full address, or a range like 10.0.0.0/8 or 2001:db8::/32.', 'bs-store' ); ?></p>
			<p><label class="screen-reader-text" for="bs-store-geo-whitelist"><?php esc_html_e( 'IP addresses always allowed', 'bs-store' ); ?></label>
			<textarea id="bs-store-geo-whitelist" name="BS_GEOLOCATION_WHITELIST" rows="10" class="large-text code" aria-describedby="bs-store-geo-whitelist-help"><?php echo esc_textarea( $bs_store_set['BS_GEOLOCATION_WHITELIST'] ); ?></textarea></p>
		</div>

		<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'bs-store' ); ?></button></p>
	</form>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Country database', 'bs-store' ); ?></h2>
		<?php if ( null === $bs_store['info'] ) : ?>
			<p><?php esc_html_e( 'No country database is installed.', 'bs-store' ); ?></p>
		<?php else : ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><?php esc_html_e( 'Database', 'bs-store' ); ?></th><td><?php echo esc_html( $bs_store['info']['type'] ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Made on', 'bs-store' ); ?></th><td><?php echo esc_html( wp_date( (string) get_option( 'date_format' ), $bs_store['info']['built'] ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Size', 'bs-store' ); ?></th><td><?php echo esc_html( (string) size_format( $bs_store['info']['bytes'] ) ); ?></td></tr>
			</table>
			<?php if ( null !== $bs_store['credit'] ) : ?>
				<p class="bs-store-geo-credit"><a href="<?php echo esc_url( $bs_store['credit']['url'] ); ?>"><?php echo esc_html( $bs_store['credit']['text'] ); ?></a></p>
			<?php endif; ?>
		<?php endif; ?>
		<h3><?php esc_html_e( 'MaxMind GeoLite2 (recommended)', 'bs-store' ); ?></h3>
		<p><?php esc_html_e( 'Upload the GeoLite2 City or Country file from your free MaxMind account, or let the store download it with your account ID and licence key.', 'bs-store' ); ?></p>
		<p><a class="button button-primary" href="<?php echo esc_url( $bs_store['maxmind'] ); ?>"><?php esc_html_e( 'Open MaxMind Geolocation', 'bs-store' ); ?></a></p>
		<h3><?php esc_html_e( 'DB-IP Lite (no account needed)', 'bs-store' ); ?></h3>
		<p><?php esc_html_e( 'The free "IP to Country Lite" database of DB-IP is used under the Creative Commons Attribution 4.0 licence: store pages show the link "IP Geolocation by DB-IP" at the bottom while geolocation uses it. Downloading it replaces a MaxMind database.', 'bs-store' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bs_store_geolocation_download">
			<?php wp_nonce_field( $bs_store['slug'] ); ?>
			<p><button type="submit" class="button"><?php esc_html_e( 'Download now from DB-IP', 'bs-store' ); ?></button></p>
		</form>
	</div>
</div>
