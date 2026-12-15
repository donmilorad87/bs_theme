<?php
/**
 * Model of the bs_store_attribute_group table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * Attribute group (Size, Colour…): the options a product combination is made of. Its values are Attribute rows.
 */
final class AttributeGroup extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'attribute_group',
			'primary' => 'id_attribute_group',
			'fields'  => array(
				'name'           => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 128,
					'validate' => 'generic_name',
				),
				'public_name'    => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 64,
					'validate' => 'generic_name',
				),
				'group_type'     => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'validate' => 'group_type',
					'default'  => 'select',
				),
				'is_color_group' => array( 'type' => self::TYPE_BOOL ),
				'position'       => array( 'type' => self::TYPE_INT ),
			),
		);
	}

	/**
	 * Saves the group; a group shown as colour swatches is a colour group.
	 */
	public function save(): bool {
		$this->set( 'is_color_group', 'color' === $this->get( 'group_type' ) ? 1 : 0 );

		return parent::save();
	}

	/**
	 * Deletes the group with its values.
	 */
	public function delete(): bool {
		$id = $this->id();
		if ( ! parent::delete() ) {
			return false;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$done = false !== $wpdb->delete( Attribute::table(), array( 'id_attribute_group' => $id ), array( '%d' ) );
		if ( ! $done ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] Deleting the values of attribute group ' . $id . ' failed: ' . $wpdb->last_error );
		}

		return $done;
	}
}
