<?php
/**
 * Outcome of importing one line.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\CsvImport;

/**
 * Created, updated or skipped, with the messages for the shop owner. A created or updated row may still carry
 * messages (an image that could not be downloaded): the row is in, one part of it is not.
 */
final class RowResult {

	public const CREATED = 'created';
	public const UPDATED = 'updated';
	public const SKIPPED = 'skipped';

	/**
	 * Constructor.
	 *
	 * @param string   $status One of the constants.
	 * @param string[] $errors Messages.
	 */
	private function __construct(
		public readonly string $status,
		public readonly array $errors
	) {}

	/**
	 * A new row was written.
	 *
	 * @param string[] $errors Parts that failed.
	 */
	public static function created( array $errors = array() ): self {
		return new self( self::CREATED, $errors );
	}

	/**
	 * An existing row was changed.
	 *
	 * @param string[] $errors Parts that failed.
	 */
	public static function updated( array $errors = array() ): self {
		return new self( self::UPDATED, $errors );
	}

	/**
	 * Nothing was written.
	 *
	 * @param string[] $errors Why.
	 */
	public static function skipped( array $errors ): self {
		return new self( self::SKIPPED, $errors );
	}
}
