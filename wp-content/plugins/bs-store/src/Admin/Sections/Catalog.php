<?php
/**
 * Catalog menu: products, categories, attributes, features, manufacturers, suppliers, tags, attachments and monitoring.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Sections;

use BlazingSun\Store\Admin\CrudScreen;
use BlazingSun\Store\Admin\CustomScreen;
use BlazingSun\Store\Admin\Pages\CategoriesPage;
use BlazingSun\Store\Admin\Pages\MonitoringPage;
use BlazingSun\Store\Admin\Pages\ProductPage;
use BlazingSun\Store\Model\Attachment;
use BlazingSun\Store\Model\Attribute;
use BlazingSun\Store\Model\AttributeGroup;
use BlazingSun\Store\Model\Category;
use BlazingSun\Store\Model\Feature;
use BlazingSun\Store\Model\FeatureValue;
use BlazingSun\Store\Model\Group;
use BlazingSun\Store\Model\Manufacturer;
use BlazingSun\Store\Model\Supplier;
use BlazingSun\Store\Model\Tag;

/**
 * Catalog section.
 */
final class Catalog {

	/**
	 * Section description.
	 *
	 * @return array{title:string,icon:string,position:int,screens:array<int,CrudScreen|CustomScreen>}
	 */
	public static function section(): array {
		return array(
			'title'    => __( 'Catalog', 'bs-store' ),
			'icon'     => 'dashicons-products',
			'position' => 10,
			'screens'  => array_merge( array( new CustomScreen( ProductPage::SLUG, __( 'Products', 'bs-store' ), ProductPage::class ) ), self::categories(), self::attributes(), self::brands(), self::others(), array( new CustomScreen( 'bs-store-monitoring', __( 'Monitoring', 'bs-store' ), MonitoringPage::class ) ) ),
		);
	}

	/**
	 * Text field.
	 *
	 * @param string $label Label.
	 * @param string $help  Help text.
	 * @return array<string,string>
	 */
	private static function text( string $label, string $help = '' ): array {
		return array(
			'label' => $label,
			'type'  => 'text',
		) + ( '' === $help ? array() : array( 'help' => $help ) );
	}

	/**
	 * Search-engine fields shared by categories, manufacturers and suppliers.
	 *
	 * @return array<string,array<string,string>>
	 */
	private static function meta(): array {
		return array(
			'meta_title'       => self::text( __( 'Page title for search engines', 'bs-store' ), __( 'Leave empty to use the name.', 'bs-store' ) ),
			'meta_description' => self::text( __( 'Description for search engines', 'bs-store' ), __( 'One or two sentences shown under the title in search results.', 'bs-store' ) ),
			'meta_keywords'    => self::text( __( 'Keywords', 'bs-store' ), __( 'Separated by commas.', 'bs-store' ) ),
		);
	}

	/**
	 * The tree page and the hidden form behind it.
	 *
	 * @return array<int,CrudScreen|CustomScreen>
	 */
	private static function categories(): array {
		return array(
			new CustomScreen( 'bs-store-categories', __( 'Categories', 'bs-store' ), CategoriesPage::class ),
			// Its list is the tree page: parent_slug hides it from the menu and sends "Back to list" and every save there.
			new CrudScreen(
				CategoriesPage::FORM_SLUG,
				__( 'Category', 'bs-store' ),
				Category::class,
				array(
					'name'   => __( 'Category', 'bs-store' ),
					'active' => __( 'Enabled', 'bs-store' ),
				),
				array(
					'name'         => self::text( __( 'Name', 'bs-store' ) ),
					'id_parent'    => array(
						'label'   => __( 'Parent category', 'bs-store' ),
						'type'    => 'select',
						'options' => array( Category::class, 'name' ),
						'help'    => __( 'Put new top-level categories under Home.', 'bs-store' ),
					),
					'active'       => array(
						'label' => __( 'Enabled', 'bs-store' ),
						'type'  => 'switch',
					),
					'description'  => array(
						'label' => __( 'Description', 'bs-store' ),
						'type'  => 'html',
					),
					'id_image'     => array(
						'label' => __( 'Cover image', 'bs-store' ),
						'type'  => 'media',
					),
					'link_rewrite' => self::text( __( 'Friendly URL', 'bs-store' ), __( 'The part of the address after the slash, for example summer-shoes. Leave empty to make it from the name.', 'bs-store' ) ),
				) + self::meta() + array(
					'groups' => array(
						'label'       => __( 'Who can see it', 'bs-store' ),
						'type'        => 'multiselect',
						'options'     => array( Group::class, 'name' ),
						'association' => array( 'category_group', 'id_category', 'id_group' ),
						// A new category starts visible to visitors, guests and customers, as in thirty bees.
						'default'     => array( Category::class, 'default_groups' ),
						'help'        => __( 'Customer groups that can see this category and its products.', 'bs-store' ),
					),
				),
				'',
				'bs-store-categories'
			),
		);
	}

	/**
	 * Attribute groups and features, each with its values.
	 *
	 * @return array<int,CrudScreen>
	 */
	private static function attributes(): array {
		$position = array(
			'label' => __( 'Position', 'bs-store' ),
			'type'  => 'number',
			'help'  => __( 'Lower numbers are shown first.', 'bs-store' ),
		);

		return array(
			new CrudScreen(
				'bs-store-attribute-groups',
				__( 'Attributes', 'bs-store' ),
				AttributeGroup::class,
				array(
					'name'       => __( 'Name', 'bs-store' ),
					'group_type' => __( 'Shown as', 'bs-store' ),
					'position'   => __( 'Position', 'bs-store' ),
				),
				array(
					'name'        => self::text( __( 'Name', 'bs-store' ), __( 'For you, in the back office, for example "Shoe size".', 'bs-store' ) ),
					'public_name' => self::text( __( 'Public name', 'bs-store' ), __( 'What customers see on the product page, for example "Size".', 'bs-store' ) ),
					'group_type'  => array(
						'label'   => __( 'Shown as', 'bs-store' ),
						'type'    => 'select',
						'options' => array(
							'select' => __( 'Drop-down list', 'bs-store' ),
							'radio'  => __( 'Radio buttons', 'bs-store' ),
							'color'  => __( 'Colour swatches', 'bs-store' ),
						),
					),
					'position'    => $position,
				)
			),
			new CrudScreen(
				'bs-store-attributes',
				__( 'Values', 'bs-store' ),
				Attribute::class,
				array(
					'name'     => __( 'Value', 'bs-store' ),
					'color'    => __( 'Colour', 'bs-store' ),
					'position' => __( 'Position', 'bs-store' ),
				),
				array(
					'name'     => self::text( __( 'Value', 'bs-store' ) ),
					'color'    => self::text( __( 'Colour', 'bs-store' ), __( 'Only for colour swatches: a colour code such as #E84C3D.', 'bs-store' ) ),
					'position' => $position,
				),
				'id_attribute_group',
				'bs-store-attribute-groups'
			),
			new CrudScreen(
				'bs-store-features',
				__( 'Features', 'bs-store' ),
				Feature::class,
				array(
					'name'     => __( 'Name', 'bs-store' ),
					'position' => __( 'Position', 'bs-store' ),
				),
				array(
					'name'     => self::text( __( 'Name', 'bs-store' ), __( 'For example Material or Weight.', 'bs-store' ) ),
					'position' => $position,
				)
			),
			new CrudScreen(
				'bs-store-feature-values',
				__( 'Values', 'bs-store' ),
				FeatureValue::class,
				array(
					'value'  => __( 'Value', 'bs-store' ),
					'custom' => __( 'Typed on a product', 'bs-store' ),
				),
				array(
					'value' => self::text( __( 'Value', 'bs-store' ), __( 'For example Cotton.', 'bs-store' ) ),
				),
				'id_feature',
				'bs-store-features'
			),
		);
	}

	/**
	 * Manufacturers and suppliers.
	 *
	 * @return array<int,CrudScreen>
	 */
	private static function brands(): array {
		$columns     = array(
			'name'   => __( 'Name', 'bs-store' ),
			'active' => __( 'Enabled', 'bs-store' ),
		);
		$name        = self::text( __( 'Name', 'bs-store' ) );
		$active      = array(
			'label' => __( 'Enabled', 'bs-store' ),
			'type'  => 'switch',
		);
		$description = array(
			'label' => __( 'Description', 'bs-store' ),
			'type'  => 'html',
		);
		$logo        = array(
			'label' => __( 'Logo', 'bs-store' ),
			'type'  => 'media',
		);

		return array(
			new CrudScreen(
				'bs-store-manufacturers',
				__( 'Manufacturers', 'bs-store' ),
				Manufacturer::class,
				$columns,
				array(
					'name'              => $name,
					'active'            => $active,
					'id_image'          => $logo,
					'short_description' => array(
						'label' => __( 'Short description', 'bs-store' ),
						'type'  => 'html',
					),
					'description'       => $description,
				) + self::meta()
			),
			new CrudScreen(
				'bs-store-suppliers',
				__( 'Suppliers', 'bs-store' ),
				Supplier::class,
				$columns,
				array(
					'name'        => $name,
					'active'      => $active,
					'id_image'    => $logo,
					'description' => $description,
				) + self::meta()
			),
		);
	}

	/**
	 * Tags and attachments.
	 *
	 * @return array<int,CrudScreen>
	 */
	private static function others(): array {
		return array(
			new CrudScreen(
				'bs-store-tags',
				__( 'Tags', 'bs-store' ),
				Tag::class,
				array( 'name' => __( 'Tag', 'bs-store' ) ),
				array( 'name' => self::text( __( 'Tag', 'bs-store' ), __( 'A word customers may search for. Products get their tags in the product editor.', 'bs-store' ) ) )
			),
			new CrudScreen(
				'bs-store-attachments',
				__( 'Attachments', 'bs-store' ),
				Attachment::class,
				array(
					'name'      => __( 'Name', 'bs-store' ),
					'mime'      => __( 'File type', 'bs-store' ),
					'file_size' => __( 'Size (bytes)', 'bs-store' ),
				),
				array(
					'file'        => array(
						'label' => __( 'File', 'bs-store' ),
						'type'  => 'media',
					),
					'name'        => self::text( __( 'Name', 'bs-store' ), __( 'Shown as the download link, for example "User manual".', 'bs-store' ) ),
					'description' => array(
						'label' => __( 'Description', 'bs-store' ),
						'type'  => 'textarea',
					),
				)
			),
		);
	}
}
