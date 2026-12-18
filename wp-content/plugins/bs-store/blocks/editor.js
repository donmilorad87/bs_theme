/**
 * BS Store blocks: one editor script for every store block (no build step).
 *
 * Each block is drawn by the server (ServerSideRender) exactly as on the site; the sidebar shows a control for each
 * attribute the block has (block.json). Products and categories come from window.bsStoreBlocks.
 */
(function (wp) {
	'use strict';

	const el = wp.element.createElement;
	const Fragment = wp.element.Fragment;
	const __ = wp.i18n.__;
	const c = wp.components;
	const be = wp.blockEditor;
	const ServerSideRender = wp.serverSideRender;
	const data = window.bsStoreBlocks || { blocks: [], products: [], categories: [] };

	function choices(list, emptyLabel) {
		return [{ value: 0, label: emptyLabel }].concat(list);
	}

	function sourceOptions(name) {
		if (name === 'bs-store/store-categories') {
			return [
				{ value: 'current', label: __('Subcategories of the page’s category', 'bs-store') },
				{ value: 'category', label: __('Subcategories of a chosen category', 'bs-store') },
			];
		}
		return [
			{ value: 'current', label: __('The page’s own list', 'bs-store') },
			{ value: 'featured', label: __('Featured (Home category)', 'bs-store') },
			{ value: 'category', label: __('A chosen category', 'bs-store') },
			{ value: 'new', label: __('New products', 'bs-store') },
			{ value: 'sale', label: __('Price drops', 'bs-store') },
			{ value: 'manual', label: __('Products I pick', 'bs-store') },
		];
	}

	const orderOptions = [
		{ value: '', label: __('Shop default', 'bs-store') },
		{ value: 'position', label: __('Featured', 'bs-store') },
		{ value: 'name:asc', label: __('Name: A to Z', 'bs-store') },
		{ value: 'name:desc', label: __('Name: Z to A', 'bs-store') },
		{ value: 'price:asc', label: __('Price: lowest first', 'bs-store') },
		{ value: 'price:desc', label: __('Price: highest first', 'bs-store') },
		{ value: 'date_add:desc', label: __('Newest first', 'bs-store') },
	];

	/** One control per attribute; null when the attribute does not apply with the current settings. */
	function control(key, name, a, set) {
		const isProduct = name.indexOf('bs-store/product-') === 0;
		const own = a.source && a.source !== 'current';
		const number = function (v) {
			return parseInt(v, 10) || 0;
		};
		switch (key) {
			case 'source':
				return el(c.SelectControl, { label: __('Show', 'bs-store'), value: a.source, options: sourceOptions(name), onChange: function (v) { set({ source: v }); } });
			case 'category':
				return a.source === 'category' ? el(c.SelectControl, { label: __('Category', 'bs-store'), value: a.category, options: choices(data.categories, __('Home category', 'bs-store')), onChange: function (v) { set({ category: number(v) }); } }) : null;
			case 'products':
				return a.source === 'manual' ? el(c.SelectControl, { multiple: true, label: __('Products', 'bs-store'), help: __('Hold Ctrl (Cmd on a Mac) to pick several.', 'bs-store'), value: (a.products || []).map(String), options: data.products, onChange: function (v) { set({ products: v.map(number) }); } }) : null;
			case 'columns':
				return el(c.RangeControl, { label: __('Columns on wide screens', 'bs-store'), value: a.columns, min: 1, max: 6, onChange: function (v) { set({ columns: v || 4 }); } });
			case 'perPage':
				return own ? el(c.RangeControl, { label: __('Number of products', 'bs-store'), value: a.perPage, min: 1, max: 48, onChange: function (v) { set({ perPage: v || 8 }); } }) : null;
			case 'order':
				return own && a.source !== 'manual' ? el(c.SelectControl, { label: __('Order', 'bs-store'), value: a.order, options: orderOptions, onChange: function (v) { set({ order: v }); } }) : null;
			case 'pagination':
				return own ? null : el(c.ToggleControl, { label: __('Page links under the list', 'bs-store'), checked: !!a.pagination, onChange: function (v) { set({ pagination: v }); } });
			case 'tabs':
				return el(c.ToggleControl, { label: __('Show as tabs', 'bs-store'), help: __('Without tabs the parts are shown one under the other.', 'bs-store'), checked: !!a.tabs, onChange: function (v) { set({ tabs: v }); } });
			case 'availability':
				return el(c.ToggleControl, { label: __('Stock line in the buy box', 'bs-store'), help: __('Turn off when you use the BS Product Availability block.', 'bs-store'), checked: !!a.availability, onChange: function (v) { set({ availability: v }); } });
			case 'heading':
				return el(c.TextControl, { label: __('Heading', 'bs-store'), value: a.heading, onChange: function (v) { set({ heading: v }); } });
			case 'kind':
				return el(c.SelectControl, { label: __('Show', 'bs-store'), value: a.kind, options: [{ value: 'manufacturer', label: __('Brands', 'bs-store') }, { value: 'supplier', label: __('Suppliers', 'bs-store') }], onChange: function (v) { set({ kind: v }); } });
			case 'sample':
				return isProduct
					? el(c.SelectControl, { label: __('Product shown in the editor', 'bs-store'), help: __('Only for this preview; the site shows the product being visited.', 'bs-store'), value: a.sample, options: choices(data.products, __('Newest product', 'bs-store')), onChange: function (v) { set({ sample: number(v) }); } })
					: el(c.SelectControl, { label: __('Category shown in the editor', 'bs-store'), help: __('Only for this preview; the site shows the page being visited.', 'bs-store'), value: a.sample, options: choices(data.categories, __('Store page', 'bs-store')), onChange: function (v) { set({ sample: number(v) }); } });
			default:
				return null;
		}
	}

	function edit(props) {
		const type = wp.blocks.getBlockType(props.name);
		const controls = Object.keys(type.attributes || {})
			.map(function (key) {
				return control(key, props.name, props.attributes, props.setAttributes);
			})
			.filter(Boolean);
		const blockProps = be.useBlockProps({ className: 'bs-store' });

		return el(
			Fragment,
			null,
			controls.length ? el(be.InspectorControls, null, el(c.PanelBody, { title: __('Settings', 'bs-store') }, controls)) : null,
			el('div', blockProps, el(c.Disabled, null, el(ServerSideRender, { block: props.name, attributes: props.attributes, EmptyResponsePlaceholder: function () { return el(c.Placeholder, { label: type.title, instructions: __('Nothing to show here with these settings.', 'bs-store') }); } })))
		);
	}

	// Title, attributes and category come from block.json (registered on the server).
	(data.blocks || []).forEach(function (name) {
		wp.blocks.registerBlockType(name, { edit: edit, save: function () { return null; } });
	});
})(window.wp);
