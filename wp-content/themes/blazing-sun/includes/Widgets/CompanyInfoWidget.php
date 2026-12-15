<?php
/**
 * Company Info Widget.
 *
 * Renders company logo, PIB / MB tax IDs, and a description block.
 *
 * @package BlazingSun
 */

namespace BlazingSun\Widgets;

use WP_Widget;
use BlazingSun\Multilang\TranslationService;

class CompanyInfoWidget extends WP_Widget {

	public const MAX_FIELD_LENGTH = 200;

	public function __construct() {
		parent::__construct(
			'bs_company_info',
			__( 'Blazing Sun: Company Info', 'blazing-sun' ),
			array(
				'description' => __( 'Displays company logo, PIB, MB, and description.', 'blazing-sun' ),
			)
		);
	}

	/**
	 * Resolve the logo attachment ID.
	 *
	 * Returns the widget-level logo if set, otherwise falls back to
	 * the customizer custom_logo theme mod.
	 */
	private function resolve_logo_id( int $instance_logo_id ): int {
		assert( $instance_logo_id >= 0, 'Logo ID must not be negative' );

		if ( $instance_logo_id > 0 ) {
			return $instance_logo_id;
		}

		return absint( get_theme_mod( 'custom_logo', 0 ) );
	}

	/**
	 * Render the widget on the frontend.
	 *
	 * @param array<string, mixed> $args     Sidebar arguments (before_widget, before_title, etc.).
	 * @param array<string, mixed> $instance Saved widget instance values.
	 */
	public function widget( $args, $instance ): void {
		assert( is_array( $args ), 'Widget args must be an array' );
		assert( is_array( $instance ), 'Widget instance must be an array' );

		$widget_logo_id = isset( $instance['logo_id'] ) ? absint( $instance['logo_id'] ) : 0;
		$logo_id        = $this->resolve_logo_id( $widget_logo_id );
		$pib            = isset( $instance['pib'] ) ? (string) $instance['pib'] : '';
		$mb             = isset( $instance['mb'] ) ? (string) $instance['mb'] : '';
		$description    = isset( $instance['description'] ) ? (string) $instance['description'] : '';

		$before_widget = isset( $args['before_widget'] ) ? (string) $args['before_widget'] : '';
		$after_widget  = isset( $args['after_widget'] ) ? (string) $args['after_widget'] : '';
		$before_title  = isset( $args['before_title'] ) ? (string) $args['before_title'] : '';
		$after_title   = isset( $args['after_title'] ) ? (string) $args['after_title'] : '';

		/* Sidebar wrappers come from sidebar registration (theme code), not user input. */
		echo wp_kses_post( $before_widget );

		if ( ! empty( $instance['title'] ) ) {
			echo wp_kses_post( $before_title )
				. esc_html( TranslationService::resolve_raw( (string) $instance['title'] ) )
				. wp_kses_post( $after_title );
		}

		echo '<div class="bs-wci">';

		if ( $logo_id > 0 ) {
			$logo_image = wp_get_attachment_image( $logo_id, 'medium', false, array( 'loading' => 'lazy' ) );
			if ( $logo_image ) {
				$home_link = function_exists( 'bs_get_language_home_url' ) ? bs_get_language_home_url() : home_url( '/' );
				echo '<div class="bs-wci-lg bs-mb16">';
				echo '<a href="' . esc_url( $home_link ) . '" rel="home">';
				/* wp_get_attachment_image returns pre-escaped <img> markup. */
				echo wp_kses_post( $logo_image );
				echo '</a>';
				echo '</div>';
			}
		}

		if ( '' !== $description ) {
			echo '<p class="bs-wci-ds bs-mb16">' . esc_html( TranslationService::resolve_raw( $description ) ) . '</p>';
		}

		if ( '' !== $pib || '' !== $mb ) {
			echo '<dl class="bs-wci-dl bs-m0 bs-p0">';

			if ( '' !== $pib ) {
				echo '<dt class="bs-wci-lb">' . esc_html__( 'PIB:', 'blazing-sun' ) . '</dt>';
				echo '<dd class="bs-wci-v bs-m0 bs-mb4">' . esc_html( $pib ) . '</dd>';
			}

			if ( '' !== $mb ) {
				echo '<dt class="bs-wci-lb">' . esc_html__( 'MB:', 'blazing-sun' ) . '</dt>';
				echo '<dd class="bs-wci-v bs-m0 bs-mb4">' . esc_html( $mb ) . '</dd>';
			}

			echo '</dl>';
		}

		echo '</div>';

		echo wp_kses_post( $after_widget );
	}

	/**
	 * Render the admin form for this widget.
	 *
	 * @param array<string, mixed>|string $instance Saved values (or empty string for fresh widget).
	 */
	public function form( $instance ): string {
		assert( is_array( $instance ) || empty( $instance ), 'Instance must be an array or empty' );

		$instance       = is_array( $instance ) ? $instance : array();
		$title          = isset( $instance['title'] ) ? (string) $instance['title'] : '';
		$widget_logo_id = isset( $instance['logo_id'] ) ? absint( $instance['logo_id'] ) : 0;
		$pib            = isset( $instance['pib'] ) ? (string) $instance['pib'] : '';
		$mb             = isset( $instance['mb'] ) ? (string) $instance['mb'] : '';
		$description    = isset( $instance['description'] ) ? (string) $instance['description'] : '';

		$customizer_logo_id = absint( get_theme_mod( 'custom_logo', 0 ) );
		$display_logo_id    = $widget_logo_id > 0 ? $widget_logo_id : $customizer_logo_id;
		$is_using_default   = ( 0 === $widget_logo_id && $customizer_logo_id > 0 );

		$logo_url = '';
		if ( $display_logo_id > 0 ) {
			$logo_url = (string) wp_get_attachment_image_url( $display_logo_id, 'thumbnail' );
		}

		$customizer_logo_url = $customizer_logo_id > 0
			? (string) wp_get_attachment_image_url( $customizer_logo_id, 'thumbnail' )
			: '';
		?>
		<div class="bs-wtp-field">
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>">
				<?php esc_html_e( 'Title:', 'blazing-sun' ); ?>
			</label>
			<div class="bs-wtp">
				<input
					class="widefat bs-wtp__target"
					id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"
					name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>"
					type="text"
					value="<?php echo esc_attr( $title ); ?>"
				>
				<button type="button" class="button bs-wtp__pick-btn"><?php esc_html_e( 'Pick Key', 'blazing-sun' ); ?></button>
				<div class="bs-wtp__dropdown" style="display:none;">
					<input type="text" class="bs-wtp__search widefat" placeholder="<?php esc_attr_e( 'Search keys...', 'blazing-sun' ); ?>">
					<ul class="bs-wtp__key-list"></ul>
				</div>
			</div>
		</div>

		<p>
			<label><?php esc_html_e( 'Logo:', 'blazing-sun' ); ?></label><br>
			<?php if ( '' !== $logo_url ) : ?>
				<img
					id="<?php echo esc_attr( $this->get_field_id( 'logo_preview' ) ); ?>"
					src="<?php echo esc_url( $logo_url ); ?>"
					style="max-width:100%;height:auto;margin-bottom:8px;display:block;"
				>
			<?php else : ?>
				<img
					id="<?php echo esc_attr( $this->get_field_id( 'logo_preview' ) ); ?>"
					src=""
					style="max-width:100%;height:auto;margin-bottom:8px;display:none;"
				>
			<?php endif; ?>
			<?php if ( $is_using_default ) : ?>
				<em style="display:block;margin-bottom:6px;color:#666;font-size:12px;">
					<?php esc_html_e( 'Using logo from Customizer. Click below to override.', 'blazing-sun' ); ?>
				</em>
			<?php endif; ?>
			<input
				type="hidden"
				id="<?php echo esc_attr( $this->get_field_id( 'logo_id' ) ); ?>"
				name="<?php echo esc_attr( $this->get_field_name( 'logo_id' ) ); ?>"
				value="<?php echo esc_attr( (string) $widget_logo_id ); ?>"
			>
			<button
				type="button"
				class="button bs-upload-logo"
				data-target="#<?php echo esc_attr( $this->get_field_id( 'logo_id' ) ); ?>"
				data-preview="#<?php echo esc_attr( $this->get_field_id( 'logo_preview' ) ); ?>"
				data-customizer-logo="<?php echo esc_url( $customizer_logo_url ); ?>"
				data-frame-title="<?php echo esc_attr__( 'Select Logo', 'blazing-sun' ); ?>"
				data-reset-label="<?php echo esc_attr__( 'Reset to Default', 'blazing-sun' ); ?>"
			>
				<?php esc_html_e( 'Select Logo', 'blazing-sun' ); ?>
			</button>
			<?php if ( $widget_logo_id > 0 ) : ?>
				<button
					type="button"
					class="button bs-remove-logo"
					data-target="#<?php echo esc_attr( $this->get_field_id( 'logo_id' ) ); ?>"
					data-preview="#<?php echo esc_attr( $this->get_field_id( 'logo_preview' ) ); ?>"
					data-customizer-logo="<?php echo esc_url( $customizer_logo_url ); ?>"
				>
					<?php esc_html_e( 'Reset to Default', 'blazing-sun' ); ?>
				</button>
			<?php endif; ?>
		</p>

		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'pib' ) ); ?>">
				<?php esc_html_e( 'PIB:', 'blazing-sun' ); ?>
			</label>
			<input
				class="widefat"
				id="<?php echo esc_attr( $this->get_field_id( 'pib' ) ); ?>"
				name="<?php echo esc_attr( $this->get_field_name( 'pib' ) ); ?>"
				type="text"
				value="<?php echo esc_attr( $pib ); ?>"
			>
		</p>

		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'mb' ) ); ?>">
				<?php esc_html_e( 'MB:', 'blazing-sun' ); ?>
			</label>
			<input
				class="widefat"
				id="<?php echo esc_attr( $this->get_field_id( 'mb' ) ); ?>"
				name="<?php echo esc_attr( $this->get_field_name( 'mb' ) ); ?>"
				type="text"
				value="<?php echo esc_attr( $mb ); ?>"
			>
		</p>

		<div class="bs-wtp-field">
			<label for="<?php echo esc_attr( $this->get_field_id( 'description' ) ); ?>">
				<?php esc_html_e( 'Description:', 'blazing-sun' ); ?>
			</label>
			<div class="bs-wtp">
				<textarea
					class="widefat bs-wtp__target"
					id="<?php echo esc_attr( $this->get_field_id( 'description' ) ); ?>"
					name="<?php echo esc_attr( $this->get_field_name( 'description' ) ); ?>"
					rows="4"
				><?php echo esc_textarea( $description ); ?></textarea>
				<button type="button" class="button bs-wtp__pick-btn"><?php esc_html_e( 'Pick Key', 'blazing-sun' ); ?></button>
				<div class="bs-wtp__dropdown" style="display:none;">
					<input type="text" class="bs-wtp__search widefat" placeholder="<?php esc_attr_e( 'Search keys...', 'blazing-sun' ); ?>">
					<ul class="bs-wtp__key-list"></ul>
				</div>
			</div>
		</div>
		<?php
		return '';
	}

	/**
	 * Sanitize and persist new instance values.
	 *
	 * @param array<string, mixed> $new_instance Submitted values.
	 * @param array<string, mixed> $old_instance Previously saved values.
	 * @return array<string, mixed>
	 */
	public function update( $new_instance, $old_instance ): array {
		assert( is_array( $new_instance ), 'New instance must be an array' );
		assert( is_array( $old_instance ), 'Old instance must be an array' );

		return array(
			'title'       => sanitize_text_field( (string) ( $new_instance['title'] ?? '' ) ),
			'logo_id'     => absint( $new_instance['logo_id'] ?? 0 ),
			'pib'         => sanitize_text_field( (string) ( $new_instance['pib'] ?? '' ) ),
			'mb'          => sanitize_text_field( (string) ( $new_instance['mb'] ?? '' ) ),
			'description' => sanitize_textarea_field( (string) ( $new_instance['description'] ?? '' ) ),
		);
	}
}
