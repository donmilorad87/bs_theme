<?php
/**
 * Tests for the filters and sorting of the back-office order list.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\OrderList;
use PHPUnit\Framework\TestCase;

final class OrderListTest extends TestCase {

	public function testNoFilterMatchesEveryOrder(): void {
		$this->assertSame(
			array(
				'sql'    => '1 = 1',
				'params' => array(),
			),
			OrderList::conditions( array() )
		);
	}

	public function testEveryFilterBecomesAPlaceholder(): void {
		$conditions = OrderList::conditions(
			array(
				'state'     => 3,
				'from'      => '2026-12-01',
				'to'        => '2026-12-08',
				'customer'  => 'ana',
				'reference' => 'XKB',
			)
		);
		$this->assertSame( '1 = 1 AND o.current_state = %d AND o.date_add >= %s AND o.date_add <= %s AND (c.email LIKE %s OR CONCAT(c.firstname, \' \', c.lastname) LIKE %s) AND o.reference LIKE %s', $conditions['sql'] );
		$this->assertSame( array( 3, '2026-12-01 00:00:00', '2026-12-08 23:59:59', '%ana%', '%ana%', '%XKB%' ), $conditions['params'] );
	}

	public function testBadDatesAndEmptyValuesAreIgnored(): void {
		$conditions = OrderList::conditions(
			array(
				'state'    => 0,
				'from'     => '01.12.2026',
				'to'       => '2026-13-45',
				'customer' => '  ',
			)
		);
		$this->assertSame( '1 = 1', $conditions['sql'] );
	}

	public function testLikeWildcardsInInputAreLiteral(): void {
		$this->assertSame( array( '%50\\%%' ), OrderList::conditions( array( 'reference' => '50%' ) )['params'] );
	}

	public function testSortingIsLimitedToKnownColumns(): void {
		$this->assertSame( 'o.id_order DESC', OrderList::order_by( 'nope', 'asc' ) );
		$this->assertSame( 'o.total_paid_tax_incl ASC', OrderList::order_by( 'total', 'asc' ) );
		$this->assertSame( 'customer_name DESC', OrderList::order_by( 'customer', 'DESC' ) );
	}
}
