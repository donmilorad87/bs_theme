<?php
/**
 * One page row of the edit form. Also printed once inside a <template> for rows added by VariantList.js.
 *
 * @var string                              $bs_abcx_index Row index, or "__i__" in the template.
 * @var array{post_id:int,selector:string} $bs_abcx_row   Row values.
 *
 * @package BlazingSun\AbcxTest
 */

defined( 'ABSPATH' ) || exit;
?>
<tr class="bs-abcx-variants__row">
	<th scope="row"><span class="bs-abcx-chip bs-abcx-variants__label"></span></th>
	<td>
		<?php
		wp_dropdown_pages(
			array(
				'name'              => 'test[variants][' . esc_attr( $bs_abcx_index ) . '][post_id]',
				'id'                => 'bs-abcx-page-' . esc_attr( $bs_abcx_index ),
				'class'             => 'bs-abcx-variants__page',
				'selected'          => (int) $bs_abcx_row['post_id'],
				'show_option_none'  => esc_html__( '— Choose a page —', 'bs-abcx-test' ),
				'option_none_value' => '',
				'post_status'       => 'publish',
			)
		);
		?>
	</td>
	<td>
		<input type="text" class="code bs-abcx-variants__selector"
			name="test[variants][<?php echo esc_attr( $bs_abcx_index ); ?>][selector]"
			value="<?php echo esc_attr( $bs_abcx_row['selector'] ); ?>"
			placeholder="#buy-now"
			pattern="[#.][A-Za-z_][A-Za-z0-9_\-]*"
			aria-label="<?php esc_attr_e( 'Conversion element (#id or .class)', 'bs-abcx-test' ); ?>">
	</td>
	<td><button type="button" class="button button-small button-link-delete bs-abcx-variants__remove"><?php esc_html_e( 'Remove', 'bs-abcx-test' ); ?></button></td>
</tr>
