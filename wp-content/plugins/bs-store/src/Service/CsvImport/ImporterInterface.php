<?php
/**
 * Contract of the importer of one kind of row (categories, products, …).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\CsvImport;

/**
 * Importers write through the models and services; every cell is sanitised by the model it lands in.
 */
interface ImporterInterface {

	/**
	 * Columns a file may hold: key => label, required, example (for the sample file) and optional aliases
	 * (other header texts that mean this column, such as the ones in thirty bees' sample files).
	 *
	 * @return array<string,array{label:string,required:bool,example:string,aliases?:string[]}>
	 */
	public function columns(): array;

	/**
	 * Imports one line.
	 *
	 * @param array<string,string> $row     Column key => trimmed cell; only mapped columns are present.
	 * @param ImportOptions        $options Choices of the import.
	 */
	public function import_row( array $row, ImportOptions $options ): RowResult;

	/**
	 * Deletes every row of this kind before an import ("delete all … before import").
	 */
	public function delete_all(): bool;
}
