<?php
/**
 * A shop of another kind (WooCommerce) read as rows of our tables, for ShopImport.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Migration;

/**
 * Rows use our column names; their own key and their links to other copied rows carry the source's ids (rewritten
 * through the id map like a thirty bees row). Extra keys a row may carry:
 * - _ours: column => value already in our ids (our country, order state, a row this import made earlier), written as is;
 * - _problems: notes for the report; _skip: why the row is left out;
 * - _media: [path inside the source's uploads folder, file name, title] of the step's media file;
 * - _no_user: a customer without a WordPress account (guest);
 * - _type: what a cart rule value points to (products, categories).
 */
interface SourceReader {

	/**
	 * Steps in order: our table => options (see Plan).
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function steps(): array;

	/**
	 * The next rows of a step from $state['offset'] on.
	 *
	 * @param array<string,mixed> $state State of the run.
	 * @param string              $table Step.
	 * @param array<string,mixed> $step  Step options.
	 * @param int                 $limit Source items to read (products, orders, …).
	 * @return array{0:array<int,array<string,mixed>>,1:int} Rows, and how many source items were read (fewer than $limit: the step is done).
	 */
	public function rows( array $state, string $table, array $step, int $limit ): array;
}
