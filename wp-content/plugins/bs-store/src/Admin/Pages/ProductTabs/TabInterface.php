<?php
/**
 * Contract of one tab of the product editor.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages\ProductTabs;

use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\Configuration;

/**
 * Every class in this folder that implements the interface is a tab: found by its file, ordered by position().
 * Adding a tab needs no edit anywhere else.
 *
 * Saving runs in this order: save() of every tab (set columns on $product, check the tab's own input), then
 * $product->save() once, then after_save() of every tab (writes that need the product id: link tables, child rows).
 * When any save() returns an error nothing is written; the editor shows the refused input again —
 * render() reads it with ProductPage::old( field, saved value ).
 *
 * A new product is saved once from the Information tab before the other tabs are shown and saved.
 */
interface TabInterface {

	/**
	 * Constructor; built once per request, so it must not do any work.
	 *
	 * @param Configuration $config Store settings.
	 */
	public function __construct( Configuration $config );

	/**
	 * Tab id, used in the address (#slug), in field ids and as the key of its errors.
	 */
	public function slug(): string;

	/**
	 * Tab title.
	 */
	public function title(): string;

	/**
	 * Place in the tab bar, lower first.
	 */
	public function position(): int;

	/**
	 * Prints the tab's fields inside the one editor form (no <form>, no nonce). Escape everything.
	 *
	 * @param Product $product Product being edited.
	 */
	public function render( Product $product ): void;

	/**
	 * Sanitises the tab's fields and sets its columns on $product with set(). Must not write to the database.
	 *
	 * @param Product             $product Product being edited (id 0 for a new one).
	 * @param array<string,mixed> $input   Posted form, already unslashed (not sanitised).
	 * @return array<string,string> Field name => error message for the shop owner (a whole sentence); empty when all is well.
	 */
	public function save( Product $product, array $input ): array;

	/**
	 * Writes what needs the saved product's id (link tables, child rows).
	 *
	 * @param Product             $product Saved product.
	 * @param array<string,mixed> $input   Posted form, already unslashed (not sanitised).
	 * @return array<string,string> Field name => error message; empty when all is well.
	 */
	public function after_save( Product $product, array $input ): array;
}
