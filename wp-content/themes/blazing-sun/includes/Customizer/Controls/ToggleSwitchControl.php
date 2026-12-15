<?php
/**
 * Toggle Switch Control
 *
 * Renders a styled on/off toggle switch instead of a plain checkbox.
 * Stores value as boolean (1 or empty).
 *
 * @package BlazingSun
 */

namespace BlazingSun\Customizer\Controls;

class ToggleSwitchControl extends \WP_Customize_Control {

	public $type = 'bs_toggle_switch';

	public function enqueue() {
		/* Styles handled by blazing-sunizer-controls CSS */
	}

	public function render_content() {
		assert( ! empty( $this->label ), 'Toggle control must have a label' );
		assert( is_string( $this->type ), 'Control type must be a string' );

		$checked = $this->value() ? 'checked' : '';
		?>
		<div class="bs-toggle-switch-control">
			<span class="customize-control-title">
				<?php echo esc_html( $this->label ); ?>
			</span>
			<?php if ( ! empty( $this->description ) ) : ?>
				<span class="description customize-control-description">
					<?php echo esc_html( $this->description ); ?>
				</span>
			<?php endif; ?>
			<label class="bs-toggle-switch">
				<input type="checkbox"
						class="bs-toggle-switch__input"
						value="1"
						<?php echo esc_attr( $checked ); ?>
						<?php $this->link(); ?>>
				<span class="bs-toggle-switch__slider"></span>
			</label>
		</div>
		<?php
	}
}
