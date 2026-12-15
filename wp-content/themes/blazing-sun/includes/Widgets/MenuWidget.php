<?php

namespace BlazingSun\Widgets;

use WP_Widget;
use BlazingSun\Multilang\TranslationService;

class MenuWidget extends WP_Widget {

	const MAX_MENUS     = 100;
	const MAX_DEPTH     = 10;
	const DEFAULT_DEPTH = 1;

	public function __construct() {
		parent::__construct(
			'bs_menu',
			__( 'Blazing Sun: Menu', 'blazing-sun' ),
			array(
				'description' => __( 'Displays a selected navigation menu.', 'blazing-sun' ),
			)
		);
	}

	public function widget( $args, $instance ) {
		assert( is_array( $args ), 'Widget args must be an array' );
		assert( is_array( $instance ), 'Widget instance must be an array' );

		$nav_menu_id = isset( $instance['nav_menu'] ) ? absint( $instance['nav_menu'] ) : 0;
		$depth       = isset( $instance['depth'] ) ? absint( $instance['depth'] ) : self::DEFAULT_DEPTH;
		$depth       = max( 1, min( self::MAX_DEPTH, $depth ) );

		assert( $depth >= 1 && $depth <= self::MAX_DEPTH, 'depth must be between 1 and MAX_DEPTH' );

		if ( 0 === $nav_menu_id ) {
			return;
		}

		$nav_menu = wp_get_nav_menu_object( $nav_menu_id );

		if ( ! $nav_menu ) {
			return;
		}

		$before_widget = isset( $args['before_widget'] ) ? (string) $args['before_widget'] : '';
		$after_widget  = isset( $args['after_widget'] ) ? (string) $args['after_widget'] : '';
		$before_title  = isset( $args['before_title'] ) ? (string) $args['before_title'] : '';
		$after_title   = isset( $args['after_title'] ) ? (string) $args['after_title'] : '';

		echo wp_kses_post( $before_widget );

		if ( ! empty( $instance['title'] ) ) {
			echo wp_kses_post( $before_title )
				. esc_html( TranslationService::resolve_raw( (string) $instance['title'] ) )
				. wp_kses_post( $after_title );
		}

		wp_nav_menu(
			array(
				'menu'            => $nav_menu_id,
				'container'       => 'nav',
				'container_class' => 'widget-menu',
				'container_attr'  => 'aria-label="' . esc_attr( $nav_menu->name ) . '"',
				'depth'           => $depth,
				'fallback_cb'     => false,
			)
		);

		echo wp_kses_post( $after_widget );
	}

	public function form( $instance ) {
		$instance    = is_array( $instance ) ? $instance : array();
		$title       = isset( $instance['title'] ) ? $instance['title'] : '';
		$nav_menu_id = isset( $instance['nav_menu'] ) ? absint( $instance['nav_menu'] ) : 0;
		$depth       = isset( $instance['depth'] ) ? absint( $instance['depth'] ) : self::DEFAULT_DEPTH;
		$nav_menus   = wp_get_nav_menus();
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
			<label for="<?php echo esc_attr( $this->get_field_id( 'nav_menu' ) ); ?>">
				<?php esc_html_e( 'Select Menu:', 'blazing-sun' ); ?>
			</label>
			<select
				class="widefat"
				id="<?php echo esc_attr( $this->get_field_id( 'nav_menu' ) ); ?>"
				name="<?php echo esc_attr( $this->get_field_name( 'nav_menu' ) ); ?>"
			>
				<option value="0"><?php esc_html_e( '&mdash; Select &mdash;', 'blazing-sun' ); ?></option>
				<?php
				$menu_count = 0;
				foreach ( $nav_menus as $menu ) {
					if ( $menu_count >= self::MAX_MENUS ) {
						break;
					}
					++$menu_count;
					?>
					<option
						value="<?php echo esc_attr( $menu->term_id ); ?>"
						<?php selected( $nav_menu_id, $menu->term_id ); ?>
					>
						<?php echo esc_html( $menu->name ); ?>
					</option>
					<?php
				}
				?>
			</select>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'depth' ) ); ?>">
				<?php esc_html_e( 'Menu Depth:', 'blazing-sun' ); ?>
			</label>
			<select
				class="widefat"
				id="<?php echo esc_attr( $this->get_field_id( 'depth' ) ); ?>"
				name="<?php echo esc_attr( $this->get_field_name( 'depth' ) ); ?>"
			>
				<?php for ( $i = 1; $i <= self::MAX_DEPTH; $i++ ) : ?>
					<option value="<?php echo esc_attr( $i ); ?>" <?php selected( $depth, $i ); ?>>
						<?php echo esc_html( $i ); ?>
					</option>
				<?php endfor; ?>
			</select>
		</p>
		<?php
	}

	public function update( $new_instance, $old_instance ) {
		assert( is_array( $new_instance ), 'New instance must be an array' );
		assert( is_array( $old_instance ), 'Old instance must be an array' );

		$instance             = array();
		$instance['title']    = sanitize_text_field( $new_instance['title'] );
		$instance['nav_menu'] = absint( $new_instance['nav_menu'] );
		$instance['depth']    = max( 1, min( self::MAX_DEPTH, absint( $new_instance['depth'] ) ) );

		assert( $instance['depth'] >= 1 && $instance['depth'] <= self::MAX_DEPTH, 'Saved depth must be valid' );

		return $instance;
	}
}
