<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Theme;

use BlazingSun\Theme\PrefixMigration;
use PHPUnit\Framework\TestCase;

final class PrefixMigrationTest extends TestCase {

	public function test_old_class_prefix_is_renamed_but_ordinary_css_is_left_alone(): void {
		$this->assertSame(
			'<div class="bs-team bs-team--grid" style="object-fit:cover;--bs-gap:2px" data-bs-id="1">select-one</div>',
			PrefixMigration::rename_classes( '<div class="ct-team ct-team--grid" style="object-fit:cover;--ct-gap:2px" data-ct-id="1">select-one</div>' )
		);
	}
}
