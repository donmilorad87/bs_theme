<?php
/**
 * Preferences → Images (thirty bees AdminImages): image settings, image types, regenerating thumbnails in steps and
 * the "Check images" report.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CrudScreen;
use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Model\ImageType;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\Images\ImageGenerator;
use BlazingSun\Store\Service\Images\ImageSizes;
use BlazingSun\Store\Service\Images\Regeneration;

/**
 * Settings and types are ordinary settings / list screens (fields below); this class is the tools page. The run
 * state of a regeneration is kept in an option, so it survives between the steps and after an interruption.
 */
final class ImagesPage implements CustomScreenInterface {

	public const SLUG          = 'bs-store-images';
	public const SETTINGS_SLUG = 'bs-store-image-settings';
	public const TYPES_SLUG    = 'bs-store-image-types';

	/** Option holding the regeneration run. */
	public const OPTION = 'bs_store_image_regeneration';

	/** Seconds one step works. */
	private const STEP_SECONDS = 8.0;

	/**
	 * Constructor.
	 *
	 * @param Configuration $config      Store settings.
	 * @param string        $plugin_file Absolute path of the main plugin file.
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly string $plugin_file
	) {}

	/**
	 * Settings of the Images screen.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function fields(): array {
		$redo = __( 'Applies to images made from now on; run "Regenerate thumbnails" for the existing ones.', 'bs-store' );

		return array(
			'BS_IMAGE_EXTENSION'          => array(
				'type'    => 'select',
				'label'   => __( 'Format of the store images', 'bs-store' ),
				'help'    => __( 'WebP files are about a third smaller than JPEG. Only formats this server can write are listed.', 'bs-store' ) . ' ' . $redo,
				'options' => self::formats(),
				'section' => __( 'Image generation', 'bs-store' ),
			),
			'BS_IMAGE_CONVERSION'         => array(
				'type'    => 'select',
				'label'   => __( 'Copy for older browsers', 'bs-store' ),
				'help'    => __( 'With a copy, browsers that cannot show the chosen format get a JPEG (or PNG for transparent images). Emails and PDFs use the copy too.', 'bs-store' ),
				'options' => array(
					'both'      => __( 'Keep a JPEG/PNG copy', 'bs-store' ),
					'converted' => __( 'Only the chosen format', 'bs-store' ),
				),
			),
			'BS_IMAGE_QUALITY'            => array(
				'type'   => 'number',
				'label'  => __( 'Image quality', 'bs-store' ),
				'help'   => __( 'From 1 (smallest files) to 100 (best picture). 90 is a good choice.', 'bs-store' ) . ' ' . $redo,
				'suffix' => '%',
				'check'  => static fn( string $value ): bool => ctype_digit( $value ) && (int) $value >= 1 && (int) $value <= 100,
			),
			'BS_IMAGE_GENERATION_METHOD'  => array(
				'type'    => 'select',
				'label'   => __( 'Fit images by', 'bs-store' ),
				'help'    => __( 'Which side of an image type decides the size. "Both sides" keeps the whole picture inside the box.', 'bs-store' ),
				'options' => array(
					ImageSizes::METHOD_AUTO   => __( 'Both sides (longest side fits)', 'bs-store' ),
					ImageSizes::METHOD_WIDTH  => __( 'Width', 'bs-store' ),
					ImageSizes::METHOD_HEIGHT => __( 'Height', 'bs-store' ),
				),
			),
			'BS_HIGHT_DPI'                => array(
				'type'  => 'switch',
				'label' => __( 'Make high-resolution images', 'bs-store' ),
				'help'  => __( 'Adds a file of double size for each type, used by sharp (retina) screens. Doubles the number of files.', 'bs-store' ),
			),
			'BS_LAZY_LOAD'                => array(
				'type'  => 'switch',
				'label' => __( 'Load images only when they scroll into view', 'bs-store' ),
				'help'  => __( 'The main product image always loads at once.', 'bs-store' ),
			),
			'BS_PRODUCT_PICTURE_MAX_SIZE' => array(
				'type'    => 'number',
				'label'   => __( 'Largest image file', 'bs-store' ),
				'help'    => __( 'For product images added in the product editor and pictures customers upload to personalise a product. 8388608 bytes = 8 MB.', 'bs-store' ),
				'suffix'  => __( 'bytes', 'bs-store' ),
				'section' => __( 'Uploads', 'bs-store' ),
				'check'   => static fn( string $value ): bool => ctype_digit( $value ) && (int) $value > 0,
			),
			'BS_PRODUCT_PICTURE_WIDTH'    => array(
				'type'   => 'number',
				'label'  => __( 'Width of customer pictures', 'bs-store' ),
				'help'   => __( 'Pictures customers upload to personalise a product are made this size.', 'bs-store' ),
				'suffix' => 'px',
				'check'  => static fn( string $value ): bool => ctype_digit( $value ) && (int) $value > 0,
			),
			'BS_PRODUCT_PICTURE_HEIGHT'   => array(
				'type'   => 'number',
				'label'  => __( 'Height of customer pictures', 'bs-store' ),
				'suffix' => 'px',
				'check'  => static fn( string $value ): bool => ctype_digit( $value ) && (int) $value > 0,
			),
		);
	}

	/**
	 * Image types list and form.
	 */
	public static function types_screen(): CrudScreen {
		$switch = static fn( string $label ): array => array(
			'type'  => 'switch',
			'label' => $label,
		);
		$side   = static fn( string $label ): array => array(
			'type'     => 'number',
			'label'    => $label,
			'suffix'   => 'px',
			'required' => true,
		);

		return new CrudScreen(
			self::TYPES_SLUG,
			__( 'Image types', 'bs-store' ),
			ImageType::class,
			array(
				'name'          => __( 'Name', 'bs-store' ),
				'width'         => __( 'Width', 'bs-store' ),
				'height'        => __( 'Height', 'bs-store' ),
				'products'      => __( 'Products', 'bs-store' ),
				'categories'    => __( 'Categories', 'bs-store' ),
				'manufacturers' => __( 'Brands', 'bs-store' ),
				'suppliers'     => __( 'Suppliers', 'bs-store' ),
				'stores'        => __( 'Stores', 'bs-store' ),
			),
			array(
				'name'                 => array(
					'type'    => 'text',
					'label'   => __( 'Name', 'bs-store' ),
					'help'    => __( 'Letters, digits, hyphens and underscores, for example home or cart. Templates ask for images by this name; renaming one the store uses shows the nearest size instead.', 'bs-store' ),
					'section' => __( 'Image type', 'bs-store' ),
				),
				'width'                => $side( __( 'Width', 'bs-store' ) ) + array( 'help' => __( 'Largest width of the image.', 'bs-store' ) ),
				'height'               => $side( __( 'Height', 'bs-store' ) ) + array( 'help' => __( 'Largest height of the image.', 'bs-store' ) ),
				'id_image_type_parent' => array(
					'type'    => 'select',
					'label'   => __( 'Use the size of', 'bs-store' ),
					'help'    => __( 'Makes this type an alias: no files of its own, the chosen type is shown instead.', 'bs-store' ),
					'options' => array( ImageType::class, 'name' ),
					'empty'   => __( 'None (own size)', 'bs-store' ),
				),
				'products'             => $switch( __( 'Product images', 'bs-store' ) ) + array( 'section' => __( 'Used for', 'bs-store' ) ),
				'categories'           => $switch( __( 'Category images', 'bs-store' ) ),
				'manufacturers'        => $switch( __( 'Brand logos', 'bs-store' ) ),
				'suppliers'            => $switch( __( 'Supplier logos', 'bs-store' ) ),
				'stores'               => $switch( __( 'Store pictures', 'bs-store' ) ),
			)
		);
	}

	/**
	 * Output formats this server's image editor can write.
	 *
	 * @return array<string,string>
	 */
	private static function formats(): array {
		$labels = array(
			'jpg'  => 'JPEG',
			'png'  => 'PNG',
			'webp' => 'WebP',
			'avif' => 'AVIF',
		);
		$out    = array();
		foreach ( ImageSizes::FORMATS as $key => $mime ) {
			if ( ! function_exists( 'wp_image_editor_supports' ) || wp_image_editor_supports( array( 'mime_type' => $mime ) ) ) {
				$out[ $key ] = $labels[ $key ];
			}
		}

		return $out;
	}

	/**
	 * Form handlers.
	 */
	public function register(): void {
		add_action( 'admin_post_bs_store_images_regenerate', array( $this, 'handle_start' ) );
		add_action( 'admin_post_bs_store_images_step', array( $this, 'handle_step' ) );
		add_action( 'admin_post_bs_store_images_stop', array( $this, 'handle_stop' ) );
	}

	/**
	 * Starts a run and does its first step.
	 */
	public function handle_start(): void {
		$this->guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in guard().
		$entity = isset( $_POST['entity'] ) ? sanitize_key( wp_unslash( $_POST['entity'] ) ) : 'all';
		$type   = isset( $_POST['type'] ) ? absint( wp_unslash( $_POST['type'] ) ) : 0;
		$erase  = isset( $_POST['erase'] );
		// phpcs:enable
		if ( 'all' !== $entity && ! isset( Regeneration::SOURCES[ $entity ] ) ) {
			$this->redirect( 'failed' );
		}
		$this->run( $this->regeneration()->start( $entity, $type, $erase ) );
	}

	/**
	 * Goes on with the run.
	 */
	public function handle_step(): void {
		$this->guard();
		$state = get_option( self::OPTION );
		if ( ! is_array( $state ) ) {
			$this->redirect( 'failed' );
		}
		$this->run( $state );
	}

	/**
	 * Forgets the run.
	 */
	public function handle_stop(): void {
		$this->guard();
		delete_option( self::OPTION );
		$this->redirect( 'saved' );
	}

	/**
	 * Prints the page.
	 */
	public function render(): void {
		$state = get_option( self::OPTION );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only report.
		$check    = isset( $_GET['check'] );
		$bs_store = array(
			'slug'     => self::SLUG,
			'state'    => is_array( $state ) ? $state : null,
			'types'    => ImageType::options( 'name' ),
			'problems' => $check ? $this->regeneration()->check( 200 ) : null,
			'formats'  => self::formats(),
			'notice'   => OrderAdmin::notice(),
		);
		require dirname( $this->plugin_file ) . '/templates/admin/images.php';
	}

	/**
	 * Does one step of a run, keeps the state and goes back to the page.
	 *
	 * @param array<string,mixed> $state Run.
	 */
	private function run( array $state ): never {
		$state = $this->regeneration()->step( $state, self::STEP_SECONDS );
		update_option( self::OPTION, $state, false );
		$this->redirect( empty( $state['finished'] ) ? 'running' : 'regenerated' );
	}

	/**
	 * The regeneration service under the current settings.
	 */
	private function regeneration(): Regeneration {
		global $wpdb;

		return new Regeneration( $wpdb, ImageGenerator::from( $this->config ) );
	}

	/**
	 * Stops the request unless the user may manage the store and sent a valid nonce.
	 */
	private function guard(): void {
		if ( ! current_user_can( AdminController::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage the store.', 'bs-store' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::SLUG );
	}

	/**
	 * Back to this page with a notice code.
	 *
	 * @param string $notice Notice code.
	 */
	private function redirect( string $notice ): never {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'            => self::SLUG,
					'bs_store_notice' => $notice,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
