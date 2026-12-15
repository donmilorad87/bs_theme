<?php
/**
 * EmailTemplateSubscriber — the "Email Templates" screens: the template
 * post type (block editor, email blocks only), its settings box (which
 * email it replaces, subject), preview, and the starter templates.
 *
 * @package BlazingSun\Email
 */

declare(strict_types=1);

namespace BlazingSun\Email;

use BlazingSun\Hooks\HookSubscriberInterface;
use BlazingSun\Services\EmailTemplate;
use WP_Post;

final class EmailTemplateSubscriber implements HookSubscriberInterface {

	public const PREVIEW_ACTION = 'bs_admin_preview_email';
	public const SEED_ACTION    = 'bs_admin_seed_email_templates';

	private const MENU_SLUG     = 'blazing-sun-settings';
	private const PAGE_SLUG     = 'bs-email';
	private const NONCE         = 'bs_email_template_settings';
	private const MAX_TEMPLATES = 200;
	/** Only administrators: a template decides what the site sends to its users. */
	private const CAPABILITY = 'manage_options';

	public function get_subscribed_hooks(): array {
		return array(
			'init'                                        => array( 'register' ),
			'allowed_block_types_all'                     => array( 'allow_email_blocks_only', 10, 2 ),
			'add_meta_boxes_' . EmailTemplates::POST_TYPE => array( 'add_settings_box' ),
			'save_post_' . EmailTemplates::POST_TYPE      => array( 'save_settings' ),
			'admin_post_' . self::PREVIEW_ACTION          => array( 'preview' ),
			'admin_post_' . self::SEED_ACTION             => array( 'create_starters' ),
			'admin_notices'                               => array( 'render_list_intro' ),
			'parent_file'                                 => array( 'highlight_parent_menu' ),
			'submenu_file'                                => array( 'highlight_email_menu' ),
			'admin_enqueue_scripts'                       => array( 'style_list_screen' ),
			'enqueue_block_assets'                        => array( 'style_editor_canvas' ),
			'manage_' . EmailTemplates::POST_TYPE . '_posts_columns' => array( 'add_event_column' ),
			'manage_' . EmailTemplates::POST_TYPE . '_posts_custom_column' => array( 'render_event_column', 10, 2 ),
		);
	}

	public function register(): void {
		$capabilities = array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts', 'create_posts' );

		register_post_type(
			EmailTemplates::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Email Templates', 'blazing-sun' ),
					'singular_name' => __( 'Email Template', 'blazing-sun' ),
					'add_new_item'  => __( 'Add Email Template', 'blazing-sun' ),
					'edit_item'     => __( 'Edit Email Template', 'blazing-sun' ),
					'search_items'  => __( 'Search Email Templates', 'blazing-sun' ),
					'not_found'     => __( 'No email templates yet.', 'blazing-sun' ),
				),
				'public'              => false,
				'show_ui'             => true,
				// Reached through the "Email Templates" tab of the Email page.
				'show_in_menu'        => false,
				// The block editor loads and saves through the REST API.
				'show_in_rest'        => true,
				'supports'            => array( 'title', 'editor', 'revisions' ),
				'capabilities'        => array_fill_keys( $capabilities, self::CAPABILITY ),
				'map_meta_cap'        => false,
				'exclude_from_search' => true,
				'template'            => array(
					array(
						'blazing-sun/email-heading',
						array(
							'level' => 1,
							'align' => 'center',
						),
					),
					array( 'blazing-sun/email-text' ),
				),
			)
		);

		$script = '/includes/Blocks/shared/email-blocks.js';
		$colors = ( new EmailTemplate() )->get_template_config();
		wp_register_script( 'bs-email-blocks', get_template_directory_uri() . $script, array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ), (string) filemtime( get_template_directory() . $script ), true );
		wp_localize_script(
			'bs-email-blocks',
			'bsEmailBlocks',
			array(
				'accent' => $colors['accent_color'],
				'title'  => $colors['title_color'],
				'border' => $colors['border_color'],
			)
		);
		foreach ( EmailTemplates::BLOCKS as $slug ) {
			register_block_type( get_template_directory() . '/includes/Blocks/email-' . $slug );
		}
	}

	/**
	 * An email template may hold email blocks only: other blocks print
	 * HTML that email programs cannot show.
	 */
	public function allow_email_blocks_only( mixed $allowed, mixed $context = null ): mixed {
		$post = is_object( $context ) && isset( $context->post ) ? $context->post : null;
		if ( ! $post instanceof WP_Post || EmailTemplates::POST_TYPE !== $post->post_type ) {
			return $allowed;
		}

		return array_map( static fn( string $slug ): string => 'blazing-sun/email-' . $slug, EmailTemplates::BLOCKS );
	}

	public function add_settings_box(): void {
		add_meta_box( 'bs_email_template_settings', __( 'Email settings', 'blazing-sun' ), array( $this, 'render_settings_box' ), EmailTemplates::POST_TYPE, 'side', 'high' );
	}

	public function render_settings_box( WP_Post $post ): void {
		$event   = (string) get_post_meta( $post->ID, EmailTemplates::META_EVENT, true );
		$subject = (string) get_post_meta( $post->ID, EmailTemplates::META_SUBJECT, true );
		$preview = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::PREVIEW_ACTION . '&post=' . $post->ID ), self::PREVIEW_ACTION );

		wp_nonce_field( self::NONCE, self::NONCE );
		?>
		<p>
			<label for="bs_email_event"><strong><?php esc_html_e( 'Used for', 'blazing-sun' ); ?></strong></label>
			<select id="bs_email_event" name="bs_email_event" class="widefat">
				<option value=""><?php esc_html_e( '— not in use —', 'blazing-sun' ); ?></option>
				<?php foreach ( EmailTemplates::events() as $bs_id => $bs_event ) : ?>
					<option value="<?php echo esc_attr( $bs_id ); ?>" <?php selected( $event, $bs_id ); ?>><?php echo esc_html( $bs_event['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<label for="bs_email_subject"><strong><?php esc_html_e( 'Subject', 'blazing-sun' ); ?></strong></label>
			<input type="text" id="bs_email_subject" name="bs_email_subject" class="widefat" value="<?php echo esc_attr( $subject ); ?>">
			<span class="description"><?php esc_html_e( 'Leave empty to keep the standard subject.', 'blazing-sun' ); ?></span>
		</p>
		<p class="description"><?php esc_html_e( 'The email is replaced once this template is published. With several published templates for the same email, the newest one is used.', 'blazing-sun' ); ?></p>
		<?php if ( 'auto-draft' !== $post->post_status ) : ?>
			<p><a class="button" href="<?php echo esc_url( $preview ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview the saved version', 'blazing-sun' ); ?></a></p>
		<?php endif; ?>

		<p><strong><?php esc_html_e( 'Placeholders', 'blazing-sun' ); ?></strong><br>
			<span class="description"><?php esc_html_e( 'Type them in the text or the subject; they are replaced when the email is sent.', 'blazing-sun' ); ?></span>
		</p>
		<p><?php esc_html_e( 'Every email:', 'blazing-sun' ); ?> <?php $this->print_placeholders( EmailTemplates::COMMON_PLACEHOLDERS ); ?></p>
		<?php foreach ( EmailTemplates::events() as $bs_event ) : ?>
			<?php if ( array() !== $bs_event['placeholders'] ) : ?>
				<p><?php echo esc_html( $bs_event['label'] ); ?>: <?php $this->print_placeholders( $bs_event['placeholders'] ); ?></p>
			<?php endif; ?>
		<?php endforeach; ?>
		<?php
	}

	/**
	 * @param array<int,string> $names Placeholder names.
	 */
	private function print_placeholders( array $names ): void {
		foreach ( $names as $name ) {
			echo '<code>{' . esc_html( $name ) . '}</code> ';
		}
	}

	public function save_settings( mixed $post_id ): void {
		$nonce = isset( $_POST[ self::NONCE ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) || ! current_user_can( self::CAPABILITY ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}
		$event   = isset( $_POST['bs_email_event'] ) ? sanitize_key( wp_unslash( $_POST['bs_email_event'] ) ) : '';
		$subject = isset( $_POST['bs_email_subject'] ) ? sanitize_text_field( wp_unslash( $_POST['bs_email_subject'] ) ) : '';

		update_post_meta( (int) $post_id, EmailTemplates::META_EVENT, isset( EmailTemplates::events()[ $event ] ) ? $event : '' );
		update_post_meta( (int) $post_id, EmailTemplates::META_SUBJECT, $subject );
	}

	/** Shows the saved template as the complete email, with example values. */
	public function preview(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to preview email templates.', 'blazing-sun' ), 403 );
		}
		check_admin_referer( self::PREVIEW_ACTION );

		$post = get_post( isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0 );
		if ( ! $post instanceof WP_Post || EmailTemplates::POST_TYPE !== $post->post_type ) {
			wp_die( esc_html__( 'Email template not found.', 'blazing-sun' ), 404 );
		}

		header( 'Content-Type: text/html; charset=utf-8' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a complete HTML email; every value in it is escaped by EmailBlockRenderer and EmailTemplate.
		echo ( new EmailTemplate() )->wrap_in_base_template( '', EmailTemplates::render( $post, EmailTemplates::sample_values() )['body'] );
		exit;
	}

	/** Creates a draft copy of the built-in email for every event that has no template yet. */
	public function create_starters(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to create email templates.', 'blazing-sun' ), 403 );
		}
		check_admin_referer( self::SEED_ACTION );

		$existing = get_posts(
			array(
				'post_type'      => EmailTemplates::POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => self::MAX_TEMPLATES,
				'fields'         => 'ids',
			)
		);
		$in_use   = array();
		foreach ( $existing as $id ) {
			$in_use[] = (string) get_post_meta( (int) $id, EmailTemplates::META_EVENT, true );
		}

		foreach ( EmailTemplates::events() as $event => $meta ) {
			if ( in_array( $event, $in_use, true ) ) {
				continue;
			}
			$created = wp_insert_post(
				array(
					'post_type'    => EmailTemplates::POST_TYPE,
					'post_status'  => 'draft',
					'post_title'   => $meta['label'],
					// wp_insert_post() expects slashed data; the block attributes hold backslash escapes.
					'post_content' => wp_slash( EmailTemplates::starter( $event ) ),
					'meta_input'   => array( EmailTemplates::META_EVENT => $event ),
				),
				true
			);
			if ( is_wp_error( $created ) ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a starter that could not be created must leave a trace.
				error_log( 'Blazing Sun: starter email template "' . $event . '" not created: ' . $created->get_error_message() );
			}
		}

		wp_safe_redirect( admin_url( 'edit.php?post_type=' . EmailTemplates::POST_TYPE ) );
		exit;
	}

	/** The template screens belong to the theme's menu… */
	public function highlight_parent_menu( mixed $parent_file ): mixed {
		return $this->is_template_screen() ? self::MENU_SLUG : $parent_file;
	}

	/** …and to its Email page. */
	public function highlight_email_menu( mixed $submenu_file ): mixed {
		return $this->is_template_screen() ? self::PAGE_SLUG : $submenu_file;
	}

	/** True on the list and the editor of email templates. */
	private function is_template_screen(): bool {
		return EmailTemplates::POST_TYPE === ( $GLOBALS['typenow'] ?? '' );
	}

	/**
	 * The two tabs of the Email page. They are links: the templates tab is
	 * WordPress' own list screen, the configuration tab is the theme's page.
	 *
	 * @param string $active 'templates' or 'config'.
	 */
	public static function render_tabs( string $active ): void {
		$tabs = array(
			'templates' => array( admin_url( 'edit.php?post_type=' . EmailTemplates::POST_TYPE ), __( 'Email Templates', 'blazing-sun' ) ),
			'config'    => array( admin_url( 'admin.php?page=' . self::PAGE_SLUG ), __( 'Configuration', 'blazing-sun' ) ),
		);

		echo '<nav class="bs-seo-tabs bs-email-tabs" aria-label="' . esc_attr__( 'Email', 'blazing-sun' ) . '">';
		foreach ( $tabs as $id => $tab ) {
			$current = $id === $active;
			echo '<a class="bs-seo-tabs__label' . ( $current ? ' bs-email-tabs__label--active' : '' ) . '" href="' . esc_url( $tab[0] ) . '"' . ( $current ? ' aria-current="page"' : '' ) . '>' . esc_html( $tab[1] ) . '</a>';
		}
		echo '</nav>';
	}

	/** Shows the tabs, explains the list screen and offers the starter templates. */
	public function render_list_intro(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || 'edit-' . EmailTemplates::POST_TYPE !== $screen->id ) {
			return;
		}
		self::render_tabs( 'templates' );
		?>
		<div class="notice notice-info">
			<p><?php esc_html_e( 'A published template replaces the email chosen in its "Used for" box. Emails without a published template keep their standard look.', 'blazing-sun' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SEED_ACTION ); ?>">
				<?php wp_nonce_field( self::SEED_ACTION ); ?>
				<p>
					<button type="submit" class="button"><?php esc_html_e( 'Create starter templates', 'blazing-sun' ); ?></button>
					<span class="description"><?php esc_html_e( 'Adds a draft copy of the standard email for every email that has no template yet. Edit it, then publish it to start using it.', 'blazing-sun' ); ?></span>
				</p>
			</form>
		</div>
		<?php
	}

	/** The list keeps WordPress' own table and actions; this gives it the look of the other theme pages. */
	public function style_list_screen(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$file   = '/assets/admin-email/css/app.css';
		if ( null === $screen || 'edit-' . EmailTemplates::POST_TYPE !== $screen->id || ! file_exists( get_template_directory() . $file ) ) {
			return;
		}
		wp_enqueue_style( 'blazing-sun-admin-email-templates', get_template_directory_uri() . $file, array(), (string) filemtime( get_template_directory() . $file ) );
	}

	/** The editor canvas looks like the email: 600px wide, white, the email font. */
	public function style_editor_canvas(): void {
		$screen = is_admin() && function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || EmailTemplates::POST_TYPE !== $screen->post_type ) {
			return;
		}
		$colors = ( new EmailTemplate() )->get_template_config();
		$css    = '.editor-styles-wrapper{font-family:Arial,Helvetica,sans-serif;font-size:' . (int) $colors['text_font_size'] . 'px;line-height:' . (float) $colors['text_line_height'] . ';color:' . sanitize_hex_color( (string) $colors['text_color'] ) . ';background:#f4f4f4;}'
			. '.editor-styles-wrapper .is-root-container{max-width:536px;margin:24px auto;padding:24px 32px;background:' . sanitize_hex_color( (string) $colors['bg_color'] ) . ';border:1px solid ' . sanitize_hex_color( (string) $colors['border_color'] ) . ';border-radius:8px;}'
			. '.editor-styles-wrapper .is-root-container>*{margin:0 0 16px;max-width:none;}'
			. '.editor-styles-wrapper .edit-post-visual-editor__post-title-wrapper{max-width:600px;margin:24px auto 0;}'
			. '.editor-styles-wrapper .editor-post-title{font-size:20px;text-align:left;}';

		wp_register_style( 'bs-email-editor', false, array(), '1' );
		wp_enqueue_style( 'bs-email-editor' );
		wp_add_inline_style( 'bs-email-editor', $css );
	}

	/**
	 * @return array<string,string>
	 */
	public function add_event_column( mixed $columns ): array {
		$columns = is_array( $columns ) ? $columns : array();
		$date    = $columns['date'] ?? null;
		unset( $columns['date'] );
		$columns['bs_email_event'] = __( 'Used for', 'blazing-sun' );
		if ( null !== $date ) {
			$columns['date'] = $date;
		}

		return $columns;
	}

	public function render_event_column( mixed $column, mixed $post_id = 0 ): void {
		if ( 'bs_email_event' !== $column ) {
			return;
		}
		$event = (string) get_post_meta( (int) $post_id, EmailTemplates::META_EVENT, true );

		echo esc_html( EmailTemplates::events()[ $event ]['label'] ?? __( '— not in use —', 'blazing-sun' ) );
	}
}
