<?php
/**
 * Tests for the pure parts of MenuService and for NodeType.
 *
 * @package BlazingSun\MegaMenu
 */

declare(strict_types=1);

namespace BlazingSun\MegaMenu\Tests;

use BlazingSun\MegaMenu\Model\MenuItem;
use BlazingSun\MegaMenu\Model\NodeType;
use BlazingSun\MegaMenu\Service\IconLibrary;
use BlazingSun\MegaMenu\Service\MenuService;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MenuServiceTest extends TestCase {

	private MenuService $service;

	protected function setUp(): void {
		$this->service = new MenuService( new IconLibrary( dirname( __DIR__, 2 ) . '/assets/icons' ) );
	}

	private static function link( string $label, string $url, array $extra = array() ): array {
		return array_merge(
			array(
				'type'  => 'link',
				'label' => $label,
				'url'   => $url,
			),
			$extra
		);
	}

	private static function category( array $children = array(), array $extra = array() ): array {
		return array_merge(
			array(
				'type'     => 'category',
				'label'    => 'Casino',
				'url'      => '/casino/',
				'children' => $children,
			),
			$extra
		);
	}

	public function testNestingRules(): void {
		$this->assertTrue( NodeType::can_nest( null, 'category' ) );
		$this->assertTrue( NodeType::can_nest( 'category', 'group' ) );
		$this->assertTrue( NodeType::can_nest( 'category', 'link' ) );
		$this->assertTrue( NodeType::can_nest( 'group', 'link' ) );
		$this->assertFalse( NodeType::can_nest( null, 'link' ) );
		$this->assertFalse( NodeType::can_nest( 'group', 'group' ) );
		$this->assertFalse( NodeType::can_nest( 'link', 'link' ) );
		$this->assertFalse( NodeType::can_nest( 'category', 'category' ) );
		$this->assertFalse( NodeType::can_nest( 'category', 'nonsense' ) );
		$this->assertFalse( NodeType::is_valid( '' ) );
	}

	public function testFlattensParentsBeforeChildrenWithSiblingOrder(): void {
		$tree = array(
			self::category(
				array(
					array(
						'type'     => 'group',
						'label'    => 'Popular',
						'children' => array( self::link( 'Slots', '/slots/' ), self::link( 'Roulette', '/roulette/' ) ),
					),
					self::link( 'All games', '/games/' ),
				)
			),
			array(
				'type'  => 'category',
				'label' => 'News',
				'url'   => 'https://example.com/news',
			),
		);

		$nodes = $this->service->normalize_tree( $tree );

		$this->assertSame( array( 'Casino', 'News', 'Popular', 'All games', 'Slots', 'Roulette' ), array_column( $nodes, 'label' ) );
		$this->assertSame( array( null, null, 0, 0, 2, 2 ), array_column( $nodes, 'parent_index' ) );
		$this->assertSame( array( 0, 1, 0, 1, 0, 1 ), array_column( $nodes, 'sort_order' ) );
	}

	public function testFieldsThatDoNotBelongToATypeAreBlanked(): void {
		$tree  = array(
			self::category(
				array(
					array(
						'type'    => 'group',
						'label'   => 'Group',
						'url'     => '/ignored/',
						'badge'   => 'x',
						'icon'    => 'gift',
						'viewAll' => 'x',
					),
					self::link(
						'Link',
						'/a/',
						array(
							'icon'    => 'gift',
							'viewAll' => 'x',
							'badge'   => 'New',
						)
					),
				),
				array(
					'icon'    => 'gift',
					'viewAll' => 'View all',
					'badge'   => '12',
				)
			),
		);
		$nodes = $this->service->normalize_tree( $tree );

		$this->assertSame( array( 'gift', 'View all', '12' ), array( $nodes[0]['icon_key'], $nodes[0]['view_all_text'], $nodes[0]['badge_text'] ) );
		$this->assertSame( array( '', '', '', '' ), array( $nodes[1]['url'], $nodes[1]['icon_key'], $nodes[1]['badge_text'], $nodes[1]['view_all_text'] ) );
		$this->assertSame( array( '', '', 'New' ), array( $nodes[2]['icon_key'], $nodes[2]['view_all_text'], $nodes[2]['badge_text'] ) );
	}

	public function testUnknownIconIsDroppedAndMarkupIsStrippedFromText(): void {
		$nodes = $this->service->normalize_tree(
			array(
				self::category(
					array(),
					array(
						'icon'  => '../../etc/passwd',
						'label' => '<b>Casino</b> <script>x</script>',
					)
				),
			)
		);

		$this->assertSame( '', $nodes[0]['icon_key'] );
		$this->assertSame( 'Casino x', $nodes[0]['label'] );
	}

	public function testIdsAreKeptAndDuplicatesBecomeNewItems(): void {
		$nodes = $this->service->normalize_tree(
			array(
				self::category( array(), array( 'id' => 5 ) ),
				self::category( array(), array( 'id' => '5' ) ),
				self::category( array(), array( 'id' => -3 ) ),
				self::category( array(), array( 'id' => 'abc' ) ),
			)
		);

		$this->assertSame( array( 5, 0, 0, 0 ), array_column( $nodes, 'id' ) );
	}

	#[DataProvider( 'invalidTrees' )]
	public function testInvalidTreesAreRejected( array $tree, string $message ): void {
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessageMatches( $message );
		$this->service->normalize_tree( $tree );
	}

	public static function invalidTrees(): array {
		return array(
			'link at top level'     => array( array( self::link( 'A', '/a/' ) ), '/not allowed/' ),
			'group inside group'    => array(
				array(
					self::category(
						array(
							array(
								'type'     => 'group',
								'label'    => 'G',
								'children' => array(
									array(
										'type'  => 'group',
										'label' => 'G2',
									),
								),
							),
						)
					),
				),
				'/not allowed/',
			),
			'unknown type'          => array(
				array(
					array(
						'type'  => 'widget',
						'label' => 'X',
					),
				),
				'/not allowed/',
			),
			'node is not an array'  => array( array( 'just a string' ), '/not allowed/' ),
			'empty label'           => array( array( self::category( array(), array( 'label' => '   ' ) ) ), '/needs a label/' ),
			'link without url'      => array( array( self::category( array( self::link( 'A', '' ) ) ) ), '/needs a URL/' ),
			'link with children'    => array( array( self::category( array( self::link( 'A', '/a/', array( 'children' => array( self::link( 'B', '/b/' ) ) ) ) ) ) ), '/cannot contain/' ),
			'javascript url'        => array( array( self::category( array( self::link( 'A', 'javascript:alert(1)' ) ) ) ), '/must start with/' ),
			'protocol-relative url' => array( array( self::category( array( self::link( 'A', '//evil.example/x' ) ) ) ), '/must start with/' ),
			'url with markup'       => array( array( self::category( array( self::link( 'A', '/a/"><script>' ) ) ) ), '/must start with/' ),
			'url longer than 500'   => array( array( self::category( array( self::link( 'A', '/' . str_repeat( 'a', 500 ) ) ) ) ), '/must start with/' ),
		);
	}

	public function testTooManyItemsAreRejected(): void {
		$links = array_fill( 0, MenuService::MAX_ITEMS, self::link( 'A', '/a/' ) );

		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessageMatches( '/at most 300/' );
		$this->service->normalize_tree( array( self::category( $links ) ) );
	}

	public function testEmptyTreeIsValid(): void {
		$this->assertSame( array(), $this->service->normalize_tree( array() ) );
	}

	private static function item( int $id, ?int $parent_id, string $type, string $label, string $url = '' ): MenuItem {
		return MenuItem::from_row(
			array(
				'id'        => $id,
				'parent_id' => $parent_id,
				'node_type' => $type,
				'label'     => $label,
				'url'       => $url,
			)
		);
	}

	private function sampleTree(): array {
		return $this->service->build_tree(
			array(
				self::item( 1, null, 'category', 'Casino', '/casino/' ),
				self::item( 2, null, 'category', 'News', 'https://local.test/news/' ),
				self::item( 3, 1, 'group', 'Popular' ),
				self::item( 4, 1, 'link', 'All games', '/games/' ),
				self::item( 5, 3, 'link', 'Slots', '/casino/slots/' ),
				self::item( 6, 99, 'link', 'Orphan', '/orphan/' ),
			)
		);
	}

	public function testBuildTreeNestsThreeLevelsAndDropsOrphans(): void {
		$tree = $this->sampleTree();

		$this->assertSame( array( 'Casino', 'News' ), array_column( $tree, 'label' ) );
		$this->assertSame( array( 'Popular', 'All games' ), array_column( $tree[0]['children'], 'label' ) );
		$this->assertSame( array( 'Slots' ), array_column( $tree[0]['children'][0]['children'], 'label' ) );
		$this->assertSame( array(), $tree[1]['children'] );
		$this->assertStringNotContainsString( 'Orphan', (string) json_encode( $tree ) );
	}

	public function testActiveLinkMarksItsGroupAndCategory(): void {
		$tree = $this->service->mark_active( $this->sampleTree(), $this->service->normalize_path( 'https://local.test/casino/slots/?page=2#top' ) );

		$this->assertTrue( $tree[0]['active'] );
		$this->assertTrue( $tree[0]['children'][0]['active'] );
		$this->assertTrue( $tree[0]['children'][0]['children'][0]['active'] );
		$this->assertFalse( $tree[0]['children'][1]['active'] );
		$this->assertFalse( $tree[1]['active'] );
	}

	public function testAbsoluteItemUrlMatchesByPathAndNothingMatchesElsewhere(): void {
		$this->assertTrue( $this->service->mark_active( $this->sampleTree(), '/news' )[1]['active'] );

		$none = $this->service->mark_active( $this->sampleTree(), '/somewhere-else' );
		$this->assertFalse( $none[0]['active'] );
		$this->assertFalse( $none[1]['active'] );
	}

	public function testNormalizePath(): void {
		$this->assertSame( '/', $this->service->normalize_path( 'https://local.test/' ) );
		$this->assertSame( '/', $this->service->normalize_path( '' ) );
		$this->assertSame( '/a/b', $this->service->normalize_path( '/a/b/?x=1' ) );
		$this->assertSame( '/a/b', $this->service->normalize_path( 'HTTPS://Local.test:8443/a/b/#frag' ) );
		$this->assertSame( '/š', $this->service->normalize_path( '/%C5%A1/' ) );
	}

	public function testEveryIconHasAFileThatSurvivesTheAllowList(): void {
		$icons = new IconLibrary( dirname( __DIR__, 2 ) . '/assets/icons' );
		foreach ( array_keys( $icons->options() ) as $key ) {
			$this->assertStringStartsWith( '<svg', $icons->svg( $key ), $key );
		}
		$this->assertSame( '', $icons->svg( '../../wp-config' ) );
	}
}
