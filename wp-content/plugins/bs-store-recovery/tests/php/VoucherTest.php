<?php
/**
 * Tests of Service\Vouchers: the single-use cart rule of a reminder step.
 *
 * @package BlazingSun\StoreRecovery
 */

declare(strict_types=1);

namespace BlazingSun\StoreRecovery\Tests;

use BlazingSun\StoreRecovery\Service\Vouchers;
use PHPUnit\Framework\TestCase;

final class VoucherTest extends TestCase {

	private static function step( array $more = array() ): array {
		return $more + array(
			'voucher'         => 1,
			'voucher_type'    => 'percent',
			'voucher_value'   => 10,
			'voucher_days'    => 7,
			'voucher_minimum' => 50,
		);
	}

	public function test_a_percent_voucher_for_one_customer_once(): void {
		$rule = Vouchers::rule( self::step(), 33, 'BACK-ABC234', '2026-12-10 12:00:00', 2, 'Abandoned cart #5' );
		$this->assertSame( 'BACK-ABC234', $rule['code'] );
		$this->assertSame( 33, $rule['id_customer'] );
		$this->assertSame( 1, $rule['quantity'] );
		$this->assertSame( 1, $rule['quantity_per_user'] );
		$this->assertSame( 0, $rule['partial_use'] );
		$this->assertSame( 10.0, $rule['reduction_percent'] );
		$this->assertSame( 0.0, $rule['reduction_amount'] );
		$this->assertSame( '2026-12-10 12:00:00', $rule['date_from'] );
		$this->assertSame( '2026-12-17 12:00:00', $rule['date_to'] );
		$this->assertSame( 50.0, $rule['minimum_amount'] );
		$this->assertSame( 2, $rule['minimum_amount_currency'] );
		$this->assertSame( 1, $rule['active'] );
		$this->assertSame( 'Abandoned cart #5', $rule['name'] );
	}

	public function test_an_amount_voucher_carries_tax_and_currency(): void {
		$rule = Vouchers::rule(
			self::step(
				array(
					'voucher_type'  => 'amount',
					'voucher_value' => 500,
				)
			),
			0,
			'BACK-X',
			'2026-12-10 12:00:00',
			2,
			'n'
		);
		$this->assertSame( 0.0, $rule['reduction_percent'] );
		$this->assertSame( 500.0, $rule['reduction_amount'] );
		$this->assertSame( 1, $rule['reduction_tax'] );
		$this->assertSame( 2, $rule['reduction_currency'] );
		$this->assertSame( 0, $rule['id_customer'], 'a visitor without a customer: the code itself is the key' );
	}

	public function test_percent_is_capped_and_bad_steps_give_no_voucher(): void {
		$this->assertSame( 100.0, Vouchers::rule( self::step( array( 'voucher_value' => 150 ) ), 1, 'C', '2026-12-10 12:00:00', 1, 'n' )['reduction_percent'] );
		$this->assertNull( Vouchers::rule( self::step( array( 'voucher' => 0 ) ), 1, 'C', '2026-12-10 12:00:00', 1, 'n' ) );
		$this->assertNull( Vouchers::rule( self::step( array( 'voucher_value' => 0 ) ), 1, 'C', '2026-12-10 12:00:00', 1, 'n' ) );
	}

	public function test_codes_are_readable_and_unique_enough(): void {
		$code = Vouchers::code();
		$this->assertMatchesRegularExpression( '/^BACK-[A-HJ-NP-Z2-9]{8}$/', $code );
		$this->assertNotSame( $code, Vouchers::code() );
	}

	public function test_value_text_for_the_message(): void {
		$this->assertSame( '10%', Vouchers::value_text( self::step(), '' ) );
		$this->assertSame( '500,00 RSD', Vouchers::value_text( self::step( array( 'voucher_type' => 'amount' ) ), '500,00 RSD' ) );
	}
}
