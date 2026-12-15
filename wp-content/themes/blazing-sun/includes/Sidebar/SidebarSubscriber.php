<?php
/**
 * SidebarSubscriber — the global sidebars (post type "Sidebars" under
 * Appearance, its settings box, the editor canvas at sidebar width), the
 * page layout settings (post meta + the "Page layout" panel of the block
 * editor) and the layout body classes.
 *
 * @package BlazingSun\Sidebar
 */

declare(strict_types=1);

namespace BlazingSun\Sidebar;

use BlazingSun\Hooks\HookSubscriberInterface;
use WP_Post;

final class SidebarSubscriber implements HookSubscriberInterface {

	private const NONCE = 'bs_sidebar_settings';
	/** Only administrators: a global sidebar shows on every page of the site. */
	private const CAPABILITY   = 'manage_options';
	private const PANEL_HANDLE = 'bs-sb-settings-panel';

	public function get_subscribed_hooks(): array {
		$type = GlobalSidebars::POST_TYPE;

		return array(
			'init'                                     => array( 'register' ),
			'add_meta_boxes_' . $type                  => array( 'add_settings_box' ),
			'save_post_' . $type                       => array( 'save_settings' ),
			'body_class'                               => array( 'body_classes' ),
			'enqueue_block_editor_assets'              => array( 'enqueue_panel' ),
			'enqueue_block_assets'                     => array( 'style_editor_canvas' ),
			'manage_' . $type . '_posts_columns'       => array( 'add_columns' ),
			'manage_' . $type . '_posts_custom_column' => array( 'render_column', 10, 2 ),
		);
	}

	public function register(): void {
		$capabilities = array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts', 'create_posts' );

		register_post_type(
			GlobalSidebars::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Sidebars', 'blazing-sun' ),
					'singular_name' => __( 'Sidebar', 'blazing-sun' ),
					'add_new_item'  => __( 'Add Sidebar', 'blazing-sun' ),
					'edit_item'     => __( 'Edit Sidebar', 'blazing-sun' ),
					'search_items'  => __( 'Search Sidebars', 'blazing-sun' ),
					'not_found'     => __( 'No sidebars yet.', 'blazing-sun' ),
				),
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => 'themes.php',
				'show_in_rest'        => true,
				'supports'            => array( 'title', 'editor', 'revisions' ),
				'capabilities'        => array_fill_keys( $capabilities, self::CAPABILITY ),
				'map_meta_cap'        => false,
				'exclude_from_search' => true,
			)
		);

		SidebarMeta::register_meta();
	}

	public function add_settings_box(): void {
		add_meta_box( 'bs_sidebar_settings', __( 'Sidebar settings', 'blazing-sun' ), array( $this, 'render_settings_box' ), GlobalSidebars::POST_TYPE, 'side', 'high' );
	}

	public function render_settings_box( WP_Post $post ): void {
		$position = $this->position( $post->ID );
		$language = (string) get_post_meta( $post->ID, GlobalSidebars::META_LANGUAGE, true );

		wp_nonce_field( self::NONCE, self::NONCE );
		?>
		<p>
			<label for="bs_sidebar_position"><strong><?php esc_html_e( 'Side', 'blazing-sun' ); ?></strong></label>
			<select id="bs_sidebar_position" name="bs_sidebar_position" class="widefat">
				<option value="left" <?php selected( $position, 'left' ); ?>><?php esc_html_e( 'Left sidebar', 'blazing-sun' ); ?></option>
				<option value="right" <?php selected( $position, 'right' ); ?>><?php esc_html_e( 'Right sidebar', 'blazing-sun' ); ?></option>
			</select>
		</p>
		<p>
			<label for="bs_sidebar_language"><strong><?php esc_html_e( 'Language', 'blazing-sun' ); ?></strong></label>
			<select id="bs_sidebar_language" name="bs_sidebar_language" class="widefat">
				<option value=""><?php esc_html_e( 'All languages', 'blazing-sun' ); ?></option>
				<?php foreach ( $this->languages() as $bs_iso2 => $bs_name ) : ?>
					<option value="<?php echo esc_attr( $bs_iso2 ); ?>" <?php selected( $language, $bs_iso2 ); ?>><?php echo esc_html( $bs_name ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p class="description"><?php esc_html_e( 'Visitors see the newest published sidebar of this side in their language; without one, the one in the default language, then one for all languages.', 'blazing-sun' ); ?></p>
		<p class="description">
			<?php esc_html_e( 'Where it shows (on/off, page types, width) is set in Appearance → Customize → BS Theme Settings → Sidebars; each page can change it in its "Page layout" panel.', 'blazing-sun' ); ?>
		</p>
		<?php
	}

	public function save_settings( mixed $post_id ): void {
		$nonce = isset( $_POST[ self::NONCE ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) || ! current_user_can( self::CAPABILITY ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}
		$position = isset( $_POST['bs_sidebar_position'] ) ? sanitize_key( wp_unslash( $_POST['bs_sidebar_position'] ) ) : '';
		$language = isset( $_POST['bs_sidebar_language'] ) ? sanitize_key( wp_unslash( $_POST['bs_sidebar_language'] ) ) : '';

		update_post_meta( (int) $post_id, GlobalSidebars::META_POSITION, in_array( $position, LayoutRules::SIDES, true ) ? $position : 'left' );
		update_post_meta( (int) $post_id, GlobalSidebars::META_LANGUAGE, isset( $this->languages()[ $language ] ) ? $language : '' );
	}

	/**
	 * @param string[] $classes Body classes.
	 * @return string[]
	 */
	public function body_classes( mixed $classes ): array {
		return SidebarRenderer::instance()->body_classes( is_array( $classes ) ? $classes : array() );
	}

	/** The "Page layout" panel of pages and posts, with the global settings it explains. */
	public function enqueue_panel(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$file   = '/includes/Blocks/shared/sidebar-settings-panel.js';
		if ( null === $screen || ! in_array( $screen->post_type, array( 'page', 'post' ), true ) ) {
			return;
		}
		/** @var array{dependencies: array<int, string>} $asset */
		$asset = include get_template_directory() . '/includes/Blocks/shared/sidebar-settings-panel.asset.php';
		wp_enqueue_script( self::PANEL_HANDLE, get_template_directory_uri() . $file, $asset['dependencies'], (string) filemtime( get_template_directory() . $file ), true );
		wp_set_script_translations( self::PANEL_HANDLE, 'blazing-sun', get_template_directory() . '/languages' );
		wp_enqueue_style( self::PANEL_HANDLE, get_template_directory_uri() . '/includes/Blocks/shared/sidebar-settings-panel.css', array( 'wp-components' ), (string) filemtime( get_template_directory() . '/includes/Blocks/shared/sidebar-settings-panel.css' ) );

		$sides = array();
		foreach ( LayoutRules::SIDES as $side ) {
			$sides[ $side ]              = LayoutSettings::side( $side );
			$sides[ $side ]['hasGlobal'] = GlobalSidebars::find( $side, GlobalSidebars::default_language(), GlobalSidebars::default_language() ) > 0;
		}
		wp_localize_script(
			self::PANEL_HANDLE,
			'bsLayout',
			array(
				'sides'            => $sides,
				'templatesWithout' => LayoutRules::TEMPLATES_WITHOUT_SIDEBARS,
				'postsPage'        => (int) get_option( 'page_for_posts' ),
				'sidebarsUrl'      => admin_url( 'edit.php?post_type=' . GlobalSidebars::POST_TYPE ),
				'settingsUrl'      => admin_url( 'customize.php?autofocus[section]=bs_sidebars_section' ),
			)
		);
	}

	/** The sidebar editor canvas is as wide as the sidebar on the site. */
	public function style_editor_canvas(): void {
		$screen = is_admin() && function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || GlobalSidebars::POST_TYPE !== $screen->post_type ) {
			return;
		}
		$post  = get_post();
		$width = LayoutSettings::side( $this->position( $post instanceof WP_Post ? $post->ID : 0 ) )['width'];

		wp_register_style( 'bs-sidebar-editor', false, array(), '1' );
		wp_enqueue_style( 'bs-sidebar-editor' );
		wp_add_inline_style( 'bs-sidebar-editor', '.editor-styles-wrapper .is-root-container{max-width:' . (int) $width . 'px;margin-inline:auto;}' );
	}

	/**
	 * @return array<string,string>
	 */
	public function add_columns( mixed $columns ): array {
		$columns = is_array( $columns ) ? $columns : array();
		$date    = $columns['date'] ?? null;
		unset( $columns['date'] );
		$columns['bs_sidebar_position'] = __( 'Side', 'blazing-sun' );
		$columns['bs_sidebar_language'] = __( 'Language', 'blazing-sun' );
		if ( null !== $date ) {
			$columns['date'] = $date;
		}

		return $columns;
	}

	public function render_column( mixed $column, mixed $post_id = 0 ): void {
		if ( 'bs_sidebar_position' === $column ) {
			echo esc_html( SidebarRenderer::instance()->label( $this->position( (int) $post_id ) ) );
		} elseif ( 'bs_sidebar_language' === $column ) {
			$language = (string) get_post_meta( (int) $post_id, GlobalSidebars::META_LANGUAGE, true );
			echo esc_html( $this->languages()[ $language ] ?? __( 'All languages', 'blazing-sun' ) );
		}
	}

	private function position( int $post_id ): string {
		return 'right' === get_post_meta( $post_id, GlobalSidebars::META_POSITION, true ) ? 'right' : 'left';
	}

	/**
	 * Enabled languages of the site: iso2 → name.
	 *
	 * @return array<string,string>
	 */
	private function languages(): array {
		$languages = function_exists( 'bs_get_language_manager' ) ? bs_get_language_manager()->get_enabled() : array();
		$names     = array();
		foreach ( $languages as $language ) {
			$names[ (string) $language['iso2'] ] = (string) ( $language['native_name'] ?? $language['iso2'] );
		}

		return $names;
	}
}
