<?php
/**
 * AbstractSection — shared dependencies for CustomizerSection implementations.
 *
 * Holds the ControlFactory + Sanitizer so concrete sections only override
 * `register()` with their section-specific control list.
 *
 * @package BlazingSun\Customizer\Section
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Section;

use BlazingSun\Customizer\ControlFactory;
use BlazingSun\Customizer\CustomizerSection;
use BlazingSun\Customizer\Support\Sanitizer;

abstract class AbstractSection implements CustomizerSection {

	public function __construct(
		protected readonly ControlFactory $factory,
		protected readonly Sanitizer $sanitizer,
	) {}
}
