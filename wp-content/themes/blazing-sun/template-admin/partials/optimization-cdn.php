<?php
/**
 * Optimization → CDN tab.
 *
 * One sub-tab per provider. The selected sub-tab is the provider that
 * becomes active on save. Secret keys are never printed back.
 *
 * @package BlazingSun
 */

use BlazingSun\Cdn\Admin\CdnAjaxController;
use BlazingSun\Cdn\CdnSettings;
use BlazingSun\Cdn\MediaSync;

$bs_cdn          = CdnSettings::load();
$bs_cdn_active   = $bs_cdn->provider();
$bs_cdn_pending  = $bs_cdn->is_push() ? MediaSync::pending( $bs_cdn->target(), 0, 1 )['remaining'] : 0;
$bs_cdn_total    = array_sum( (array) wp_count_attachments() );
$bs_cdn_labels   = array(
	'account'    => __( 'Account ID', 'blazing-sun' ),
	'endpoint'   => __( 'Endpoint URL', 'blazing-sun' ),
	'region'     => __( 'Region', 'blazing-sun' ),
	'bucket'     => __( 'Bucket', 'blazing-sun' ),
	'access_key' => __( 'Access key ID', 'blazing-sun' ),
	'secret_key' => __( 'Secret access key', 'blazing-sun' ),
	'prefix'     => __( 'Folder inside the bucket (optional)', 'blazing-sun' ),
	'public_url' => __( 'Public URL of the bucket or of the CDN in front of it', 'blazing-sun' ),
);
$bs_cdn_examples = array(
	'endpoint'   => 'https://minio.example.com:9000',
	'region'     => 'eu-central-1',
	'prefix'     => 'media',
	'public_url' => 'https://cdn.example.com',
);
$bs_cdn_tabs     = array( CdnSettings::OFF => __( 'Off', 'blazing-sun' ) );
foreach ( CdnSettings::push_providers() as $bs_cdn_id => $bs_cdn_definition ) {
	$bs_cdn_tabs[ $bs_cdn_id ] = (string) $bs_cdn_definition['label'];
}
$bs_cdn_tabs[ CdnSettings::PULL ] = __( 'Pull CDN (Kinsta, Cloudflare, Bunny, …)', 'blazing-sun' );
?>
<section class="bs-cdn" data-bs-cdn data-nonce="<?php echo esc_attr( wp_create_nonce( CdnAjaxController::NONCE_ACTION ) ); ?>">
	<h3><?php esc_html_e( 'CDN for media files', 'blazing-sun' ); ?></h3>
	<p class="description">
		<?php esc_html_e( 'Serves media library files from a CDN. Works on its own: it does not depend on the cache settings on the other tabs. Pick a provider tab, fill it in and save — that provider becomes the active one.', 'blazing-sun' ); ?>
	</p>

	<form class="bs-seo-form" data-bs-cdn-form>
		<div class="bs-cdn__tabs" role="radiogroup" aria-label="<?php esc_attr_e( 'CDN provider', 'blazing-sun' ); ?>">
			<?php foreach ( $bs_cdn_tabs as $bs_cdn_id => $bs_cdn_label ) : ?>
				<label class="bs-cdn__tab">
					<input type="radio" name="bs_cdn_provider" value="<?php echo esc_attr( $bs_cdn_id ); ?>" <?php checked( $bs_cdn_active, $bs_cdn_id ); ?>>
					<span><?php echo esc_html( $bs_cdn_label ); ?></span>
				</label>
			<?php endforeach; ?>
		</div>

		<div class="bs-cdn__panel" data-bs-cdn-panel="<?php echo esc_attr( CdnSettings::OFF ); ?>" <?php echo CdnSettings::OFF === $bs_cdn_active ? '' : 'hidden'; ?>>
			<p class="bs-seo-field__hint"><?php esc_html_e( 'Media files are served from this site. Files already copied to a bucket stay there.', 'blazing-sun' ); ?></p>
		</div>

		<?php foreach ( CdnSettings::push_providers() as $bs_cdn_id => $bs_cdn_definition ) : ?>
			<?php
			$bs_cdn_saved  = $bs_cdn->fields( $bs_cdn_id );
			$bs_cdn_fields = array_merge( (array) $bs_cdn_definition['fields'], array( 'bucket', 'access_key', 'secret_key', 'prefix', 'public_url' ) );
			?>
			<div class="bs-cdn__panel" data-bs-cdn-panel="<?php echo esc_attr( $bs_cdn_id ); ?>" <?php echo $bs_cdn_id === $bs_cdn_active ? '' : 'hidden'; ?>>
				<p class="bs-seo-field__hint">
					<?php esc_html_e( 'Push storage: every media file is uploaded to the bucket. The bucket (or the CDN in front of it) must allow public read. "Test connection" checks exactly that.', 'blazing-sun' ); ?>
				</p>
				<?php foreach ( $bs_cdn_fields as $bs_cdn_field ) : ?>
					<?php $bs_cdn_input_id = 'bs_cdn_' . $bs_cdn_id . '_' . $bs_cdn_field; ?>
					<div class="bs-seo-field">
						<label for="<?php echo esc_attr( $bs_cdn_input_id ); ?>"><?php echo esc_html( $bs_cdn_labels[ $bs_cdn_field ] ); ?></label>
						<?php if ( 'secret_key' === $bs_cdn_field ) : ?>
							<input type="password" autocomplete="new-password" class="bs-seo-form__input" id="<?php echo esc_attr( $bs_cdn_input_id ); ?>" data-bs-cdn-field="secret_key" value=""
								placeholder="<?php echo esc_attr( empty( $bs_cdn_saved['secret_key'] ) ? '' : __( 'Saved — leave empty to keep it', 'blazing-sun' ) ); ?>">
						<?php else : ?>
							<input type="text" class="bs-seo-form__input" id="<?php echo esc_attr( $bs_cdn_input_id ); ?>" data-bs-cdn-field="<?php echo esc_attr( $bs_cdn_field ); ?>"
								value="<?php echo esc_attr( $bs_cdn_saved[ $bs_cdn_field ] ?? '' ); ?>" placeholder="<?php echo esc_attr( $bs_cdn_examples[ $bs_cdn_field ] ?? '' ); ?>">
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endforeach; ?>

		<div class="bs-cdn__panel" data-bs-cdn-panel="<?php echo esc_attr( CdnSettings::PULL ); ?>" <?php echo CdnSettings::PULL === $bs_cdn_active ? '' : 'hidden'; ?>>
			<p class="bs-seo-field__hint">
				<?php esc_html_e( 'Pull CDN: the CDN fetches files from this site by itself, nothing is uploaded. Create a zone that points at this site (Kinsta CDN, Cloudflare, BunnyCDN, KeyCDN, CloudFront) and enter its address. On Kinsta hosting with the Kinsta CDN switched on, leave this Off: Kinsta already rewrites the URLs.', 'blazing-sun' ); ?>
			</p>
			<div class="bs-seo-field">
				<label for="bs_cdn_pull_url"><?php esc_html_e( 'CDN URL', 'blazing-sun' ); ?></label>
				<input type="url" class="bs-seo-form__input" id="bs_cdn_pull_url" data-bs-cdn-field="url" value="<?php echo esc_attr( $bs_cdn->fields( CdnSettings::PULL )['url'] ?? '' ); ?>" placeholder="https://cdn.example.com">
			</div>
		</div>

		<div class="bs-seo-form__actions">
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Save and activate', 'blazing-sun' ); ?></button>
			<button type="button" class="button" data-bs-cdn-test><?php esc_html_e( 'Test connection', 'blazing-sun' ); ?></button>
			<button type="button" class="button" data-bs-cdn-sync <?php disabled( ! $bs_cdn->is_push() ); ?>><?php esc_html_e( 'Copy media to the bucket', 'blazing-sun' ); ?></button>
		</div>
		<p class="bs-cdn__status" data-bs-cdn-status role="status" aria-live="polite">
			<?php
			if ( $bs_cdn->is_push() ) {
				printf(
					/* translators: 1: number of media files already in the bucket, 2: total number of media files */
					esc_html__( '%1$d of %2$d media files are in the bucket and served from it.', 'blazing-sun' ),
					(int) max( 0, $bs_cdn_total - $bs_cdn_pending ),
					(int) $bs_cdn_total
				);
			}
			?>
		</p>
	</form>
</section>
