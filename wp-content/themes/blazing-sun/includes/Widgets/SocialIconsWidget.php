<?php

namespace BlazingSun\Widgets;

use WP_Widget;
use BlazingSun\Multilang\TranslationService;

class SocialIconsWidget extends WP_Widget {

	const MAX_ICONS = 50;

	public function __construct() {
		parent::__construct(
			'bs_social_icons',
			__( 'Blazing Sun: Social Icons', 'blazing-sun' ),
			array(
				'description' => __( 'Displays social network icons from Blazing Sun Theme Settings.', 'blazing-sun' ),
			)
		);
	}

	public function widget( $args, $instance ) {
		assert( is_array( $args ), 'Widget args must be an array' );
		assert( is_array( $instance ), 'Widget instance must be an array' );

		$enabled = get_option( 'bs_social_icons_enabled', 'on' );
		if ( false === $enabled || 'off' === $enabled || '0' === $enabled ) {
			return;
		}

		/* Option may be stored as JSON string or already-decoded array — handle both. */
		$networks_raw = get_option( 'bs_social_networks', '[]' );
		if ( is_array( $networks_raw ) ) {
			$networks = $networks_raw;
		} else {
			$networks = json_decode( stripslashes( (string) $networks_raw ), true );
		}

		if ( ! is_array( $networks ) || empty( $networks ) ) {
			return;
		}

		$before_widget = isset( $args['before_widget'] ) ? $args['before_widget'] : '';
		$after_widget  = isset( $args['after_widget'] ) ? $args['after_widget'] : '';
		$before_title  = isset( $args['before_title'] ) ? $args['before_title'] : '';
		$after_title   = isset( $args['after_title'] ) ? $args['after_title'] : '';

		echo wp_kses_post( $before_widget );

		if ( ! empty( $instance['title'] ) ) {
			echo wp_kses_post( $before_title )
				. esc_html( TranslationService::resolve_raw( (string) $instance['title'] ) )
				. wp_kses_post( $after_title );
		}

		echo '<div class="bs-wsi">';
		echo '<div class="bs-si bs-df bs-aic" role="list" aria-label="' . esc_attr__( 'Social Networks', 'blazing-sun' ) . '">';

		$icon_count = 0;

		foreach ( $networks as $network ) {
			if ( $icon_count >= self::MAX_ICONS ) {
				break;
			}
			++$icon_count;

			$name     = isset( $network['name'] ) ? $network['name'] : '';
			$url      = isset( $network['url'] ) ? $network['url'] : '';
			$icon_id  = isset( $network['icon_id'] ) ? absint( $network['icon_id'] ) : 0;
			$icon_url = isset( $network['icon_url'] ) ? $network['icon_url'] : '';

			if ( empty( $url ) ) {
				continue;
			}

			echo '<a href="' . esc_url( $url ) . '"'
				. ' class="bs-dif bs-aic bs-jcc"'
				. ' target="_blank"'
				. ' rel="noopener noreferrer"'
				. ' title="' . esc_attr( $name ) . '"'
				. ' role="listitem">';

			if ( $icon_id && function_exists( 'bs_get_attachment_image' ) ) {
				echo wp_kses_post(
					bs_get_attachment_image(
						$icon_id,
						'thumbnail',
						array(
							'alt'     => esc_attr( $name ),
							'loading' => 'lazy',
						)
					)
				);
			} elseif ( $icon_url ) {
				echo '<img src="' . esc_url( $icon_url ) . '" alt="' . esc_attr( $name ) . '" loading="lazy">';
			}

			echo '</a>';
		}

		if ( get_theme_mod( 'bs_social_share_enabled', true ) ) {
			if ( wp_script_is( 'blazing-sun-share-js', 'registered' ) ) {
				wp_enqueue_script( 'blazing-sun-share-js' );
			}
			echo '<button'
				. ' type="button"'
				. ' class="bs-si-sh bs-si-shf bs-dif bs-aic bs-jcc bs-cur-p bs-p0"'
				. ' data-url="' . esc_url( home_url( '/' ) ) . '"'
				. ' data-title="' . esc_attr( get_bloginfo( 'name' ) ) . '"'
				. ' data-text="' . esc_attr( get_bloginfo( 'description' ) ) . '"'
				. ' title="' . esc_attr__( 'Share with a friend', 'blazing-sun' ) . '"'
				. ' role="listitem"'
				. ' aria-label="' . esc_attr__( 'Share with a friend', 'blazing-sun' ) . '">'
				. '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" fill="currentColor" aria-hidden="true">'
				. '<path d="M18 16.08c-.76 0-1.44.3-1.96.77L8.91 12.7c.05-.23.09-.46.09-.7s-.04-.47-.09-.7l7.05-4.11c.54.5 1.25.81 2.04.81 1.66 0 3-1.34 3-3s-1.34-3-3-3-3 1.34-3 3c0 .24.04.47.09.7L8.04 9.81C7.5 9.31 6.79 9 6 9c-1.66 0-3 1.34-3 3s1.34 3 3 3c.79 0 1.5-.31 2.04-.81l7.12 4.16c-.05.21-.08.43-.08.65 0 1.61 1.31 2.92 2.92 2.92s2.92-1.31 2.92-2.92-1.31-2.92-2.92-2.92z"/>'
				. '</svg>'
				. '</button>';
		}

		echo '</div>';
		echo '</div>';

		echo wp_kses_post( $after_widget );
	}

	public function form( $instance ) {
		$title = is_array( $instance ) && isset( $instance['title'] ) ? $instance['title'] : '';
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
		<p class="description">
			<?php esc_html_e( 'Icons are managed in Blazing Sun Theme > SEO > Social Icons.', 'blazing-sun' ); ?>
		</p>
		<?php
	}

	public function update( $new_instance, $old_instance ) {
		assert( is_array( $new_instance ), 'New instance must be an array' );
		assert( is_array( $old_instance ), 'Old instance must be an array' );

		$instance          = array();
		$instance['title'] = sanitize_text_field( $new_instance['title'] );

		return $instance;
	}
}
