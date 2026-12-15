<?php
/**
 * Model of the bs_store_log table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * One log entry. Written through Service\Logger.
 */
final class Log extends ObjectModel {

	public const INFORMATIVE = 1;
	public const WARNING     = 2;
	public const ERROR       = 3;
	public const MAJOR       = 4;

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'log',
			'primary' => 'id_log',
			'fields'  => array(
				'severity'    => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'error_code'  => array( 'type' => self::TYPE_INT ),
				'message'     => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
				),
				'object_type' => array(
					'type' => self::TYPE_STRING,
					'size' => 32,
				),
				'object_id'   => array( 'type' => self::TYPE_INT ),
				'id_employee' => array( 'type' => self::TYPE_INT ),
				'date_add'    => array( 'type' => self::TYPE_DATE ),
				'date_upd'    => array( 'type' => self::TYPE_DATE ),
			),
		);
	}

	/**
	 * Severity names, for lists and the e-mail subject.
	 *
	 * @return array<int,string>
	 */
	public static function severities(): array {
		return array(
			self::INFORMATIVE => __( 'Information', 'bs-store' ),
			self::WARNING     => __( 'Warning', 'bs-store' ),
			self::ERROR       => __( 'Error', 'bs-store' ),
			self::MAJOR       => __( 'Major issue (crash)', 'bs-store' ),
		);
	}
}
