<?php
/**
 * The arithmetic behind the key-figure tiles: shares and averages never divide by zero and read like thirty bees'.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\AdminKpis;
use PHPUnit\Framework\TestCase;

final class AdminKpisTest extends TestCase {

	public function test_percent(): void {
		$this->assertSame( '0 %', AdminKpis::percent( 0, 0 ), 'nothing to count' );
		$this->assertSame( '37.5 %', AdminKpis::percent( 3, 8 ) );
		$this->assertSame( '100 %', AdminKpis::percent( 4, 4 ) );
		$this->assertSame( '33.3 %', AdminKpis::percent( 1, 3 ) );
	}

	public function test_average(): void {
		$this->assertSame( 0.0, AdminKpis::average( 10.0, 0 ) );
		$this->assertSame( 2.5, AdminKpis::average( 10.0, 4 ) );
	}

	public function test_ratio(): void {
		$this->assertSame( '0', AdminKpis::ratio( 5, 0 ) );
		$this->assertSame( '1.67', AdminKpis::ratio( 5, 3 ) );
		$this->assertSame( '2', AdminKpis::ratio( 4, 2 ) );
	}
}
