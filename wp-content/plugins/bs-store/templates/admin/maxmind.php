<?php
/**
 * Preferences → MaxMind Geolocation.
 *
 * Expects $bs_store: slug, info (CountryDatabase::info() or null), credit (url, text; or null), full_path,
 * local_path, account, has_key, edition, auto_update, geolocation (URL of the Geolocation screen), max_size, notice.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Pages\MaxMindPage;
use BlazingSun\Store\Service\Geolocation\MaxMindDownload;

defined( 'ABSPATH' ) || exit;

$bs_store_info    = $bs_store['info'];
$bs_store_maxmind = null !== $bs_store_info && 'maxmind' === $bs_store_info['vendor'];
$bs_store_code    = array( 'code' => array() );
$bs_store_link    = array(
	'a'      => array(
		'href'   => array(),
		'target' => array(),
		'rel'    => array(),
	),
	'strong' => array(),
	'code'   => array(),
);
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'MaxMind Geolocation', 'bs-store' ); ?></h1>
		<p><?php esc_html_e( 'Geolocation services based on MaxMind GeoIP2 database', 'bs-store' ); ?> · <a href="<?php echo esc_url( $bs_store['geolocation'] ); ?>"><?php esc_html_e( 'Geolocation settings and IP test', 'bs-store' ); ?></a></p>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>

	<?php if ( null === $bs_store_info ) : ?>
		<div class="bs-admin-notice bs-admin-notice--error"><?php esc_html_e( 'MaxMind database not installed!', 'bs-store' ); ?></div>
	<?php else : ?>
		<div class="bs-admin-section">
			<h2><?php echo esc_html( $bs_store_maxmind ? __( 'You have a valid database file', 'bs-store' ) : __( 'A DB-IP database is in use', 'bs-store' ) ); ?></h2>
			<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store_maxmind ? 'success' : 'info' ); ?>">
				<?php
				echo esc_html(
					$bs_store_maxmind
						? __( 'Congratulations! You have a valid database file installed on your system.', 'bs-store' )
						: __( 'MaxMind database not installed! The free DB-IP country database is used instead. Upload a MaxMind file below to use MaxMind.', 'bs-store' )
				);
				?>
			</div>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><?php esc_html_e( 'Database type', 'bs-store' ); ?></th><td><?php echo esc_html( $bs_store_info['type'] ); ?></td></tr>
				<?php if ( '' !== $bs_store_info['description'] ) : ?>
					<tr><th scope="row"><?php esc_html_e( 'Database name', 'bs-store' ); ?></th><td><?php echo esc_html( $bs_store_info['description'] ); ?></td></tr>
				<?php endif; ?>
				<tr><th scope="row"><?php esc_html_e( 'Database build time', 'bs-store' ); ?></th><td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $bs_store_info['built'] ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Records', 'bs-store' ); ?></th><td><?php echo esc_html( number_format_i18n( $bs_store_info['nodes'] ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Size', 'bs-store' ); ?></th><td><?php echo esc_html( (string) size_format( $bs_store_info['bytes'] ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Database file', 'bs-store' ); ?></th><td><code class="bs-store-break"><?php echo esc_html( $bs_store_info['path'] ); ?></code></td></tr>
			</table>
			<?php if ( null !== $bs_store['credit'] ) : ?>
				<p class="bs-store-geo-credit"><?php esc_html_e( 'Credit shown on store pages, as the licence asks:', 'bs-store' ); ?> <a href="<?php echo esc_url( $bs_store['credit']['url'] ); ?>"><?php echo esc_html( $bs_store['credit']['text'] ); ?></a></p>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Upload MaxMind Database', 'bs-store' ); ?></h2>
		<div class="bs-admin-notice bs-admin-notice--info"><div>
			<p><?php echo wp_kses( __( 'You need a <strong>MaxMind database file</strong> for geolocation to work. Follow these steps to get the newest version of the database:', 'bs-store' ), $bs_store_link ); ?></p>
			<ol>
				<li>
					<?php
					echo wp_kses(
						sprintf(
							/* translators: 1: MaxMind sign-up address, 2: MaxMind log-in address. */
							__( '<a href="%1$s" target="_blank" rel="noopener">Create</a> a free MaxMind account, or <a href="%2$s" target="_blank" rel="noopener">log in</a> to your account if you already have one.', 'bs-store' ),
							esc_url( MaxMindPage::SIGNUP_URL ),
							esc_url( MaxMindPage::LOGIN_URL )
						),
						$bs_store_link
					);
					?>
				</li>
				<li><?php echo wp_kses( __( 'After registering, you can download the <strong>GeoLite2 City</strong> database (Download Databases, format "GeoIP2 Binary (.mmdb)").', 'bs-store' ), $bs_store_link ); ?></li>
				<li><?php echo wp_kses( __( 'Optional: extract the downloaded archive and check that it contains the database file <code>GeoLite2-City.mmdb</code>. You can also upload the .tar.gz file just as you downloaded it; the store takes the database out itself.', 'bs-store' ), $bs_store_link ); ?></li>
				<li><?php echo wp_kses( __( 'Upload <code>GeoLite2-City.mmdb</code> (or the .tar.gz) with the form below.', 'bs-store' ), $bs_store_link ); ?></li>
			</ol>
		</div></div>
		<h3><?php esc_html_e( 'Upload database', 'bs-store' ); ?></h3>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
			<input type="hidden" name="action" value="bs_store_maxmind_upload">
			<?php wp_nonce_field( $bs_store['slug'] ); ?>
			<p>
				<label for="bs-store-mm-file"><?php esc_html_e( 'Select database file', 'bs-store' ); ?></label><br>
				<input type="file" id="bs-store-mm-file" name="database" accept=".mmdb,.gz,.tgz,.tar" aria-describedby="bs-store-mm-file-help" data-bs-store-geo-file>
			</p>
			<p class="description" id="bs-store-mm-file-help">
				<?php
				printf(
					/* translators: %s: largest upload size, e.g. 256 MB. */
					esc_html__( 'Accepted: .mmdb, .mmdb.gz, .tar.gz, .tgz or .tar with a GeoLite2 City or Country database (DB-IP country files work too). Largest file this server accepts: %s.', 'bs-store' ),
					esc_html( (string) $bs_store['max_size'] )
				);
				?>
			</p>
			<p><button type="submit" class="button button-primary" disabled data-bs-store-geo-upload><?php esc_html_e( 'Upload database', 'bs-store' ); ?></button></p>
		</form>
	</div>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Download automatically with your MaxMind account', 'bs-store' ); ?></h2>
		<p><?php esc_html_e( 'Instead of uploading, the store can download the database from MaxMind for you. In your MaxMind account, open Manage License Keys, create a key, and copy your account ID and the key here.', 'bs-store' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bs_store_maxmind_account">
			<?php wp_nonce_field( $bs_store['slug'] ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="bs-store-mm-account"><?php esc_html_e( 'Account ID', 'bs-store' ); ?></label></th>
					<td><input type="text" id="bs-store-mm-account" name="BS_MAXMIND_ACCOUNT_ID" class="regular-text code" inputmode="numeric" autocomplete="off" value="<?php echo esc_attr( $bs_store['account'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="bs-store-mm-key"><?php esc_html_e( 'Licence key', 'bs-store' ); ?></label></th>
					<td>
						<p><?php echo $bs_store['has_key'] ? esc_html__( 'Saved.', 'bs-store' ) : esc_html__( 'Not set.', 'bs-store' ); ?></p>
						<input type="password" id="bs-store-mm-key" name="BS_MAXMIND_LICENSE_KEY" value="" class="regular-text" autocomplete="new-password" placeholder="<?php echo esc_attr( $bs_store['has_key'] ? __( 'Type a new value to replace it', 'bs-store' ) : __( 'Enter the value', 'bs-store' ) ); ?>">
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="bs-store-mm-edition"><?php esc_html_e( 'Database', 'bs-store' ); ?></label></th>
					<td>
						<select id="bs-store-mm-edition" name="BS_MAXMIND_EDITION" aria-describedby="bs-store-mm-edition-help">
							<?php foreach ( MaxMindDownload::EDITIONS as $bs_store_edition ) : ?>
								<option value="<?php echo esc_attr( $bs_store_edition ); ?>"<?php selected( $bs_store['edition'], $bs_store_edition ); ?>><?php echo esc_html( $bs_store_edition ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description" id="bs-store-mm-edition-help"><?php esc_html_e( 'The store only needs the country. GeoLite2 Country is much smaller (about 10 MB against 60 MB); GeoLite2 City is what thirty bees uses.', 'bs-store' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Monthly update', 'bs-store' ); ?></th>
					<td>
						<?php
						echo wp_kses(
							sprintf(
								/* translators: 1: "on" or "off", 2: address of the Geolocation screen. */
								__( 'Automatic updates are %1$s. Switch them on or off with "Update the database every month" on the <a href="%2$s">Geolocation</a> screen; with an account saved here they come from MaxMind.', 'bs-store' ),
								$bs_store['auto_update'] ? __( 'on', 'bs-store' ) : __( 'off', 'bs-store' ),
								esc_url( $bs_store['geolocation'] )
							),
							$bs_store_link
						);
						?>
					</td>
				</tr>
			</table>
			<p>
				<button type="submit" class="button button-primary" name="bs_store_download" value="1"><?php esc_html_e( 'Save and download now', 'bs-store' ); ?></button>
				<button type="submit" class="button"><?php esc_html_e( 'Save', 'bs-store' ); ?></button>
			</p>
		</form>
	</div>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Troubleshooting', 'bs-store' ); ?></h2>
		<div class="bs-admin-notice bs-admin-notice--info"><div>
			<p><?php esc_html_e( 'If you have problems uploading the database with the form above, you can always do it by hand.', 'bs-store' ); ?></p>
			<p>
				<?php
				echo wp_kses(
					sprintf(
						/* translators: %s: path of the database file inside the WordPress folder. */
						__( 'Use an FTP program to upload the database file to <code>%s</code> inside your WordPress installation (rename it to exactly this name). The store checks it the first time it is used; a file that is not a valid database is ignored and logged.', 'bs-store' ),
						esc_html( $bs_store['local_path'] )
					),
					$bs_store_code
				);
				?>
			</p>
			<p>
				<?php
				echo wp_kses(
					sprintf(
						/* translators: %s: full server path of the database file. */
						__( 'Full server path to this file is <code>%s</code>', 'bs-store' ),
						esc_html( $bs_store['full_path'] )
					),
					$bs_store_code
				);
				?>
			</p>
			<p><?php esc_html_e( 'The folder is closed to visitors: the MaxMind licence does not allow the file to be downloadable from your site.', 'bs-store' ); ?></p>
		</div></div>
	</div>
</div>
