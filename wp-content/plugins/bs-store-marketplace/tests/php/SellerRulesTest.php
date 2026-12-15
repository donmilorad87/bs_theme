<?php
/**
 * Seller states, product visibility, commission rates and shop addresses.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Tests;

use BlazingSun\StoreMarketplace\Service\SellerRules;
use PHPUnit\Framework\TestCase;

final class SellerRulesTest extends TestCase {

	public function testAllowedTransitions(): void {
		$this->assertSame( SellerRules::ACTIVE, SellerRules::transition( SellerRules::PENDING, 'approve' ) );
		$this->assertSame( SellerRules::REJECTED, SellerRules::transition( SellerRules::PENDING, 'reject' ) );
		$this->assertSame( SellerRules::SUSPENDED, SellerRules::transition( SellerRules::ACTIVE, 'suspend' ) );
		$this->assertSame( SellerRules::ACTIVE, SellerRules::transition( SellerRules::SUSPENDED, 'reinstate' ) );
		$this->assertSame( SellerRules::PENDING, SellerRules::transition( SellerRules::REJECTED, 'reapply' ) );
	}

	public function testRefusedTransitions(): void {
		$this->assertNull( SellerRules::transition( SellerRules::ACTIVE, 'approve' ) );
		$this->assertNull( SellerRules::transition( SellerRules::REJECTED, 'suspend' ) );
		$this->assertNull( SellerRules::transition( SellerRules::SUSPENDED, 'reject' ) );
		$this->assertNull( SellerRules::transition( SellerRules::PENDING, 'reinstate' ) );
		$this->assertNull( SellerRules::transition( SellerRules::ACTIVE, 'reapply' ) );
		$this->assertNull( SellerRules::transition( 'unknown', 'approve' ) );
		$this->assertNull( SellerRules::transition( SellerRules::PENDING, 'delete' ) );
	}

	public function testFirstStatusFollowsTheAutoApproveSetting(): void {
		$this->assertSame( SellerRules::PENDING, SellerRules::first_status( false ) );
		$this->assertSame( SellerRules::ACTIVE, SellerRules::first_status( true ) );
		$this->assertSame( SellerRules::APPROVED, SellerRules::first_moderation( false ) );
		$this->assertSame( SellerRules::PENDING_REVIEW, SellerRules::first_moderation( true ) );
	}

	public function testAProductIsLiveOnlyWhenSellerSwitchAndApprovalAllowIt(): void {
		$this->assertTrue( SellerRules::product_live( SellerRules::ACTIVE, SellerRules::APPROVED, true ) );
		$this->assertFalse( SellerRules::product_live( SellerRules::SUSPENDED, SellerRules::APPROVED, true ) );
		$this->assertFalse( SellerRules::product_live( SellerRules::PENDING, SellerRules::APPROVED, true ) );
		$this->assertFalse( SellerRules::product_live( SellerRules::ACTIVE, SellerRules::PENDING_REVIEW, true ) );
		$this->assertFalse( SellerRules::product_live( SellerRules::ACTIVE, SellerRules::REJECTED_PRODUCT, true ) );
		$this->assertFalse( SellerRules::product_live( SellerRules::ACTIVE, SellerRules::APPROVED, false ) );
	}

	public function testRateParsing(): void {
		$this->assertSame( 10.0, SellerRules::rate( '10' ) );
		$this->assertSame( 12.5, SellerRules::rate( '12,5' ) );
		$this->assertSame( 0.0, SellerRules::rate( '0' ) );
		$this->assertSame( 100.0, SellerRules::rate( '100' ) );
		$this->assertNull( SellerRules::rate( '' ) );
		$this->assertNull( SellerRules::rate( '100.1' ) );
		$this->assertNull( SellerRules::rate( '-1' ) );
		$this->assertNull( SellerRules::rate( 'ten' ) );
		$this->assertNull( SellerRules::rate( '1e2' ) );
	}

	public function testCommissionRatePrecedence(): void {
		$this->assertSame( 5.0, SellerRules::commission_rate( '5', '8', '10' ) );
		$this->assertSame( 8.0, SellerRules::commission_rate( '', '8', '10' ) );
		$this->assertSame( 10.0, SellerRules::commission_rate( '', '', '10' ) );
		$this->assertSame( 0.0, SellerRules::commission_rate( '', '', 'broken' ) );
		$this->assertSame( 0.0, SellerRules::commission_rate( '0', '8', '10' ), 'an override of 0 is a real rate' );
	}

	public function testSlugs(): void {
		$this->assertSame( 'cafe-mira', SellerRules::slug( '  Café Mira! ' ) );
		$this->assertSame( '', SellerRules::slug( '!!!' ) );
		$this->assertFalse( SellerRules::slug_allowed( 'products' ), 'dashboard paths are reserved' );
		$this->assertFalse( SellerRules::slug_allowed( 'ab' ) );
		$this->assertFalse( SellerRules::slug_allowed( 'Bad Slug' ) );
		$this->assertTrue( SellerRules::slug_allowed( 'cafe-mira' ) );
	}

	public function testOwnership(): void {
		$this->assertTrue( SellerRules::owns( 4, 4 ) );
		$this->assertFalse( SellerRules::owns( 5, 4 ) );
		$this->assertFalse( SellerRules::owns( null, 4 ), 'the shop\'s own products belong to no seller' );
		$this->assertFalse( SellerRules::owns( 0, 0 ) );
	}
}
