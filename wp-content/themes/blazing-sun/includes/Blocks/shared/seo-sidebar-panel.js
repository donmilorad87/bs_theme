/**
 * SEO Sidebar Panel — Block Editor Plugin (vanilla JS).
 *
 * Full PluginSidebar with four tabs: SEO, Social, Schema, Advanced.
 * Saves all meta via bs_seo_* post meta keys (registered in SeoMeta.php).
 * Uses bsSeoAnalysis.analyze() from seo-analysis-engine.js for scoring.
 *
 * No JSX. No imports. IIFE pattern matching sidebar-settings-panel.js.
 * All loops bounded (NASA Power-of-10 compliant).
 *
 * @package BlazingSun
 */
(function (wp) {
	'use strict';

	/* ── WordPress Dependencies ───────────────────────────────────── */
	const el               = wp.element.createElement;
	const Fragment         = wp.element.Fragment;
	const useState         = wp.element.useState;
	const useEffect        = wp.element.useEffect;
	const registerPlugin   = wp.plugins.registerPlugin;
	/* WP 6.6+: PluginSidebar moved from wp.editPost to wp.editor */
	const PluginSidebar = (wp.editor && wp.editor.PluginSidebar) || (wp.editPost && wp.editPost.PluginSidebar);
	const PluginSidebarMoreMenuItem = (wp.editor && wp.editor.PluginSidebarMoreMenuItem) || (wp.editPost && wp.editPost.PluginSidebarMoreMenuItem);
	const TextControl      = wp.components.TextControl;
	const TextareaControl  = wp.components.TextareaControl;
	const SelectControl    = wp.components.SelectControl;
	const ToggleControl    = wp.components.ToggleControl;
	const PanelBody        = wp.components.PanelBody;
	const Button           = wp.components.Button;
	const useSelect        = wp.data.useSelect;
	const useDispatch      = wp.data.useDispatch;
	const __               = wp.i18n.__;
	const MediaUpload      = wp.blockEditor.MediaUpload;

	/* ── Constants ────────────────────────────────────────────────── */
	const MAX_CHECKS       = 20;
	const MAX_IMAGES       = 5000;
	const MAX_BLOCKS       = 5000;
	const TITLE_MIN        = 30;
	const TITLE_MAX        = 60;
	const DESC_MIN         = 120;
	const DESC_MAX         = 160;
	const SIDEBAR_NAME     = 'bs-seo-sidebar';

	/* ── Meta Keys (must match SeoMeta.php) ───────────────────────── */
	const META = {
		title:           'bs_seo_title',
		description:     'bs_seo_description',
		keywords:        'bs_seo_keywords',
		canonical:       'bs_seo_canonical',
		focusKeyword:    'bs_seo_focus_keyword',
		robotsIndex:     'bs_seo_robots_index',
		robotsFollow:    'bs_seo_robots_follow',
		robotsAdvanced:  'bs_seo_robots_advanced',
		ogTitle:         'bs_seo_og_title',
		ogDescription:   'bs_seo_og_description',
		ogImage:         'bs_seo_og_image',
		ogImageId:       'bs_seo_og_image_id',
		ogType:          'bs_seo_og_type',
		twitterCard:     'bs_seo_twitter_card',
		twitterTitle:    'bs_seo_twitter_title',
		twitterDescription: 'bs_seo_twitter_description',
		twitterImage:    'bs_seo_twitter_image',
		twitterImageId:  'bs_seo_twitter_image_id',
		schemaType:      'bs_seo_schema_type',
		schemaData:      'bs_seo_schema_data',
		breadcrumbHide:    'bs_seo_breadcrumb_hide',
		sitemapExcluded:   'bs_seo_sitemap_excluded',
		score:             'bs_seo_score',
	};

	/* ── Helpers ──────────────────────────────────────────────────── */

	/**
	 * Get a meta value with a string fallback.
	 *
	 * @param {Object} meta     Post meta object.
	 * @param {string} key      Meta key.
	 * @param {string} fallback Default value.
	 * @return {string}
	 */
	function getMeta(meta, key, fallback) {
		if (meta && typeof meta[key] !== 'undefined' && meta[key] !== null) {
			return String(meta[key]);
		}
		return fallback || '';
	}

	/**
	 * Get an integer meta value.
	 *
	 * @param {Object} meta     Post meta object.
	 * @param {string} key      Meta key.
	 * @param {number} fallback Default value.
	 * @return {number}
	 */
	function getMetaInt(meta, key, fallback) {
		if (meta && typeof meta[key] !== 'undefined') {
			const val = parseInt(meta[key], 10);
			return isNaN(val) ? (fallback || 0) : val;
		}
		return fallback || 0;
	}

	/**
	 * Extract image data from editor blocks (bounded loop).
	 *
	 * @param {Array} blocks Top-level blocks from the editor.
	 * @return {Array<{alt: string}>}
	 */
	function extractImages(blocks) {
		const images = [];
		const stack  = blocks.slice(0);
		let iter   = 0;

		while (stack.length > 0 && iter < MAX_BLOCKS) {
			iter++;
			const block = stack.shift();

			if (!block) {
				continue;
			}

			if (block.name === 'core/image') {
				const alt = (block.attributes && block.attributes.alt) ? block.attributes.alt : '';
				images.push({ alt: alt });

				if (images.length >= MAX_IMAGES) {
					break;
				}
			}

			/* Push inner blocks onto stack */
			if (block.innerBlocks && block.innerBlocks.length > 0) {
				const innerMax = block.innerBlocks.length < 500 ? block.innerBlocks.length : 500;

				for (let j = 0; j < innerMax; j++) {
					stack.push(block.innerBlocks[j]);
				}
			}
		}

		return images;
	}

	/**
	 * Determine character counter state class.
	 *
	 * @param {number} len  Current length.
	 * @param {number} min  Minimum good length.
	 * @param {number} max  Maximum good length.
	 * @return {string} CSS modifier class.
	 */
	function charCounterClass(len, min, max) {
		if (len === 0) {
			return 'bs-seo-char-counter--bad';
		}
		if (len >= min && len <= max) {
			return 'bs-seo-char-counter--good';
		}
		return 'bs-seo-char-counter--warning';
	}

	/* ── SVG Score Circle Component ──────────────────────────────── */

	/**
	 * Render an SVG donut chart with the SEO score.
	 *
	 * @param {Object} props
	 * @param {number} props.score SEO score 0-100.
	 * @return {Object} React element.
	 */
	function ScoreCircle(props) {
		const score  = props.score || 0;
		const size   = 80;
		const stroke = 6;
		const radius = (size - stroke) / 2;
		const circumference = 2 * Math.PI * radius;
		const progress      = circumference - (score / 100) * circumference;

		/* Color based on score */
		let color = '#DC2626'; /* red < 40 */
		if (score >= 70) {
			color = '#059669'; /* green */
		} else if (score >= 40) {
			color = '#D97706'; /* orange */
		}

		/* Label text */
		let label = 'Poor';
		if (score >= 70) {
			label = 'Good';
		} else if (score >= 40) {
			label = 'OK';
		}

		return el('div', { className: 'bs-seo-score-circle' },
			el('svg', {
				width:  size,
				height: size,
				viewBox: '0 0 ' + size + ' ' + size,
			},
				/* Background circle */
				el('circle', {
					cx:          size / 2,
					cy:          size / 2,
					r:           radius,
					fill:        'none',
					stroke:      '#e0e0e0',
					strokeWidth: stroke,
				}),
				/* Progress circle */
				el('circle', {
					cx:               size / 2,
					cy:               size / 2,
					r:                radius,
					fill:             'none',
					stroke:           color,
					strokeWidth:      stroke,
					strokeDasharray:  circumference,
					strokeDashoffset: progress,
					strokeLinecap:    'round',
					transform:        'rotate(-90 ' + (size / 2) + ' ' + (size / 2) + ')',
					style:            { transition: 'stroke-dashoffset 0.4s ease' },
				}),
				/* Score text */
				el('text', {
					x:          size / 2,
					y:          size / 2 + 1,
					textAnchor: 'middle',
					dominantBaseline: 'middle',
					fontSize:   '18px',
					fontWeight: '700',
					fill:       color,
				}, String(score))
			),
			el('span', { className: 'bs-seo-score-circle__label', style: { color: color } }, label)
		);
	}

	/* ── Character Counter Component ─────────────────────────────── */

	function CharCounter(props) {
		const len      = props.length || 0;
		const min      = props.min || 0;
		const max      = props.max || 999;
		const cssClass = 'bs-seo-char-counter ' + charCounterClass(len, min, max);

		return el('div', { className: cssClass },
			len + ' / ' + min + '-' + max + ' ' + __('characters', 'blazing-sun')
		);
	}

	/* ── Analysis Checklist Component ────────────────────────────── */

	function AnalysisChecklist(props) {
		const checks = props.checks || [];
		const max    = checks.length < MAX_CHECKS ? checks.length : MAX_CHECKS;

		const statusIcons = {
			good:    '\u2713',  /* checkmark */
			warning: '!',
			bad:     '\u2717',  /* cross */
		};

		const items = [];

		for (let i = 0; i < max; i++) {
			const check = checks[i];

			items.push(
				el('li', {
					key:       check.id,
					className: 'bs-seo-analysis-list__item',
				},
					el('span', {
						className: 'bs-seo-analysis-list__icon bs-seo-analysis-list__icon--' + check.status,
					}, statusIcons[check.status] || '?'),
					el('span', { className: 'bs-seo-analysis-list__content' },
						el('span', { className: 'bs-seo-analysis-list__label' }, check.label),
						el('span', { className: 'bs-seo-analysis-list__detail' }, check.detail)
					)
				)
			);
		}

		return el('ul', { className: 'bs-seo-analysis-list' }, items);
	}

	/* ── SERP Preview Component ──────────────────────────────────── */

	function SerpPreview(props) {
		const title       = props.title || __('Page Title', 'blazing-sun');
		const url         = props.url || 'https://example.com/page';
		const description = props.description || __('Add a meta description to see a preview.', 'blazing-sun');

		return el('div', { className: 'bs-seo-serp-preview' },
			el('p', { className: 'bs-seo-serp-preview__title' }, title),
			el('p', { className: 'bs-seo-serp-preview__url' }, url),
			el('p', { className: 'bs-seo-serp-preview__description' }, description)
		);
	}

	/* ── Social Preview Component ────────────────────────────────── */

	function SocialPreview(props) {
		const imageUrl    = props.imageUrl || '';
		const title       = props.title || __('Social Share Title', 'blazing-sun');
		const description = props.description || '';
		const domain      = props.domain || 'example.com';
		const variant     = props.variant || '';

		let wrapperClass = 'bs-seo-social-preview';
		if (variant) {
			wrapperClass += ' bs-seo-social-preview--' + variant;
		}

		const imageStyle = {};
		if (imageUrl) {
			imageStyle.backgroundImage = 'url(' + imageUrl + ')';
		}

		return el('div', { className: wrapperClass },
			el('div', {
				className: 'bs-seo-social-preview__image',
				style:     imageStyle,
			}, imageUrl ? null : __('No image selected', 'blazing-sun')),
			el('div', { className: 'bs-seo-social-preview__body' },
				el('p', { className: 'bs-seo-social-preview__domain' }, domain),
				el('p', { className: 'bs-seo-social-preview__title' }, title),
				description ? el('p', { className: 'bs-seo-social-preview__description' }, description) : null
			)
		);
	}

	/* ── Image Upload Component ──────────────────────────────────── */

	function ImageUploadField(props) {
		const imageUrl  = props.imageUrl || '';
		const imageId   = props.imageId || 0;
		const onSelect  = props.onSelect;
		const onRemove  = props.onRemove;
		const label     = props.label || __('Image', 'blazing-sun');

		return el('div', { className: 'components-base-control' },
			el('label', { className: 'components-base-control__label' }, label),
			el('div', { className: 'bs-seo-image-upload' },
				imageUrl
					? el('div', {
						className: 'bs-seo-image-upload__preview',
						style: { backgroundImage: 'url(' + imageUrl + ')' },
					})
					: null,
				el('div', { className: 'bs-seo-image-upload__actions' },
					el(MediaUpload, {
						onSelect: function (media) {
							if (media && media.url) {
								onSelect(media);
							}
						},
						allowedTypes: ['image'],
						value:  imageId,
						render: function (renderProps) {
							return el(Button, {
								variant:  'secondary',
								isSmall:  true,
								onClick:  renderProps.open,
							}, imageUrl ? __('Replace', 'blazing-sun') : __('Select Image', 'blazing-sun'));
						},
					}),
					imageUrl
						? el(Button, {
							variant:     'link',
							isSmall:     true,
							isDestructive: true,
							onClick:     onRemove,
						}, __('Remove', 'blazing-sun'))
						: null
				)
			)
		);
	}

	/* ── TAB 1: SEO Tab ──────────────────────────────────────────── */

	function SeoTab(props) {
		const meta      = props.meta;
		const editPost  = props.editPost;
		const postTitle = props.postTitle;
		const postUrl   = props.postUrl;
		const content   = props.content;
		const blocks    = props.blocks;

		const focusKeyword = getMeta(meta, META.focusKeyword, '');
		const seoTitle     = getMeta(meta, META.title, '');
		const description  = getMeta(meta, META.description, '');
		const keywords     = getMeta(meta, META.keywords, '');
		const canonical    = getMeta(meta, META.canonical, '');

		/* Effective title for SERP preview */
		const displayTitle = seoTitle || postTitle || '';

		/* Run analysis */
		const images   = extractImages(blocks);
		let analysis = null;

		if (typeof window.bsSeoAnalysis !== 'undefined' && typeof window.bsSeoAnalysis.analyze === 'function') {
			analysis = window.bsSeoAnalysis.analyze({
				title:        displayTitle,
				description:  description,
				focusKeyword: focusKeyword,
				content:      content,
				url:          postUrl,
				headings:     [],
				images:       images,
				links:        [],
			});
		}

		const score  = analysis ? analysis.score : 0;
		const checks = analysis ? analysis.checks : [];

		/* Save score to meta */
		useEffect(function () {
			const currentScore = getMetaInt(meta, META.score, 0);

			if (currentScore !== score) {
				const update = {};
				update[META.score] = score;
				editPost.editPost({ meta: update });
			}
		}, [score]);

		function updateMeta(key, value) {
			const update = {};
			update[key] = value;
			editPost.editPost({ meta: update });
		}

		return el('div', { className: 'bs-seo-tab-content' },
			/* Score circle */
			el(ScoreCircle, { score: score }),

			/* Focus keyword */
			el(TextControl, {
				label:    __('Focus Keyword', 'blazing-sun'),
				value:    focusKeyword,
				onChange: function (val) { updateMeta(META.focusKeyword, val); },
				help:     __('The primary keyword you want this page to rank for.', 'blazing-sun'),
			}),

			el('hr', { className: 'bs-seo-divider' }),

			/* Meta title */
			el(TextControl, {
				label:    __('Meta Title', 'blazing-sun'),
				value:    seoTitle,
				onChange: function (val) { updateMeta(META.title, val); },
				placeholder: postTitle || __('Enter SEO title...', 'blazing-sun'),
			}),
			el(CharCounter, { length: (seoTitle || postTitle || '').length, min: TITLE_MIN, max: TITLE_MAX }),

			/* Meta description */
			el(TextareaControl, {
				label:    __('Meta Description', 'blazing-sun'),
				value:    description,
				onChange: function (val) { updateMeta(META.description, val); },
				rows:     3,
				placeholder: __('Enter meta description...', 'blazing-sun'),
			}),
			el(CharCounter, { length: description.length, min: DESC_MIN, max: DESC_MAX }),

			/* Keywords */
			el(TextControl, {
				label:    __('Keywords', 'blazing-sun'),
				value:    keywords,
				onChange: function (val) { updateMeta(META.keywords, val); },
				help:     __('Comma-separated list of keywords.', 'blazing-sun'),
			}),

			/* Canonical URL */
			el(TextControl, {
				label:    __('Canonical URL', 'blazing-sun'),
				value:    canonical,
				onChange: function (val) { updateMeta(META.canonical, val); },
				help:     __('Leave empty to use the default URL.', 'blazing-sun'),
				type:     'url',
			}),

			el('hr', { className: 'bs-seo-divider' }),

			/* SERP Preview */
			el('h3', { className: 'bs-seo-section-heading' }, __('Search Preview', 'blazing-sun')),
			el(SerpPreview, {
				title:       displayTitle,
				url:         postUrl,
				description: description,
			}),

			el('hr', { className: 'bs-seo-divider' }),

			/* Analysis Checklist */
			el('h3', { className: 'bs-seo-section-heading' }, __('SEO Analysis', 'blazing-sun')),
			el(AnalysisChecklist, { checks: checks })
		);
	}

	/* ── TAB 2: Social Tab ───────────────────────────────────────── */

	function SocialTab(props) {
		const meta      = props.meta;
		const editPost  = props.editPost;
		const postTitle = props.postTitle;
		const siteUrl   = props.siteUrl || '';
		const seoDefaults = (typeof window !== 'undefined' && window.bsSeoSidebarData) ? window.bsSeoSidebarData : {};
		const defaultOgImage = seoDefaults.defaultOgImage || '';
		const siteLogo = seoDefaults.siteLogo || '';

		const featuredMediaId = useSelect(function (select) {
			return select('core/editor').getEditedPostAttribute('featured_media') || 0;
		}, []);

		const featuredMedia = useSelect(function (select) {
			if (!featuredMediaId) {
				return null;
			}
			return select('core').getMedia(featuredMediaId);
		}, [featuredMediaId]);

		let featuredImageUrl = '';
		if (featuredMedia) {
			if (featuredMedia.source_url) {
				featuredImageUrl = featuredMedia.source_url;
			} else if (featuredMedia.media_details && featuredMedia.media_details.sizes && featuredMedia.media_details.sizes.full) {
				featuredImageUrl = featuredMedia.media_details.sizes.full.source_url || '';
			}
		}

		/* Facebook OG */
		const ogTitle       = getMeta(meta, META.ogTitle, '');
		const ogDescription = getMeta(meta, META.ogDescription, '');
		const ogImage       = getMeta(meta, META.ogImage, '');
		const ogImageId     = getMetaInt(meta, META.ogImageId, 0);
		const ogType        = getMeta(meta, META.ogType, 'website');

		/* Twitter */
		const twitterCard   = getMeta(meta, META.twitterCard, 'summary');
		const twitterTitle  = getMeta(meta, META.twitterTitle, '');
		const twitterDesc   = getMeta(meta, META.twitterDescription, '');
		const twitterImage  = getMeta(meta, META.twitterImage, '');
		const twitterImageId = getMetaInt(meta, META.twitterImageId, 0);

		const ogPreviewImage = ogImage || featuredImageUrl || defaultOgImage || siteLogo || '';
		const twitterPreviewImage = twitterImage || ogPreviewImage;

		/* Domain from site URL */
		let domain = '';
		if (siteUrl) {
			const match = siteUrl.match(/\/\/([^/]+)/);
			if (match) {
				domain = match[1];
			}
		}

		function updateMeta(key, value) {
			const update = {};
			update[key] = value;
			editPost.editPost({ meta: update });
		}

		function updateMetaPair(key1, val1, key2, val2) {
			const update = {};
			update[key1] = val1;
			update[key2] = val2;
			editPost.editPost({ meta: update });
		}

		return el('div', { className: 'bs-seo-tab-content' },

			/* ── Facebook OG ─────────────────────────────────────── */
			el(PanelBody, {
				title:       __('Facebook / Open Graph', 'blazing-sun'),
				initialOpen: true,
			},
				el(TextControl, {
					label:    __('OG Title', 'blazing-sun'),
					value:    ogTitle,
					onChange: function (val) { updateMeta(META.ogTitle, val); },
					placeholder: postTitle,
				}),

				el(TextareaControl, {
					label:    __('OG Description', 'blazing-sun'),
					value:    ogDescription,
					onChange: function (val) { updateMeta(META.ogDescription, val); },
					rows:     2,
				}),

				el(ImageUploadField, {
					label:    __('OG Image', 'blazing-sun'),
					imageUrl: ogImage,
					imageId:  ogImageId,
					onSelect: function (media) {
						updateMetaPair(META.ogImage, media.url, META.ogImageId, media.id);
					},
					onRemove: function () {
						updateMetaPair(META.ogImage, '', META.ogImageId, 0);
					},
				}),

				el(SelectControl, {
					label:    __('OG Type', 'blazing-sun'),
					value:    ogType,
					options: [
						{ label: 'Website',     value: 'website' },
						{ label: 'Article',     value: 'article' },
						{ label: 'Profile',     value: 'profile' },
						{ label: 'Product',     value: 'product' },
						{ label: 'Video',       value: 'video.other' },
						{ label: 'Music',       value: 'music.song' },
					],
					onChange: function (val) { updateMeta(META.ogType, val); },
				}),

				/* Facebook Preview Card */
				el('h3', { className: 'bs-seo-section-heading' }, __('Preview', 'blazing-sun')),
				el(SocialPreview, {
					imageUrl:    ogPreviewImage,
					title:       ogTitle || postTitle,
					description: ogDescription,
					domain:      domain,
				})
			),

			/* ── Twitter ─────────────────────────────────────────── */
			el(PanelBody, {
				title:       __('Twitter', 'blazing-sun'),
				initialOpen: false,
			},
				el(SelectControl, {
					label:    __('Card Type', 'blazing-sun'),
					value:    twitterCard,
					options: [
						{ label: __('Summary', 'blazing-sun'),             value: 'summary' },
						{ label: __('Summary Large Image', 'blazing-sun'), value: 'summary_large_image' },
					],
					onChange: function (val) { updateMeta(META.twitterCard, val); },
				}),

				el(TextControl, {
					label:    __('Twitter Title', 'blazing-sun'),
					value:    twitterTitle,
					onChange: function (val) { updateMeta(META.twitterTitle, val); },
					placeholder: postTitle,
				}),

				el(TextareaControl, {
					label:    __('Twitter Description', 'blazing-sun'),
					value:    twitterDesc,
					onChange: function (val) { updateMeta(META.twitterDescription, val); },
					rows:     2,
				}),

				el(ImageUploadField, {
					label:    __('Twitter Image', 'blazing-sun'),
					imageUrl: twitterImage,
					imageId:  twitterImageId,
					onSelect: function (media) {
						updateMetaPair(META.twitterImage, media.url, META.twitterImageId, media.id);
					},
					onRemove: function () {
						updateMetaPair(META.twitterImage, '', META.twitterImageId, 0);
					},
				}),

				/* Twitter Preview Card */
				el('h3', { className: 'bs-seo-section-heading' }, __('Preview', 'blazing-sun')),
				el(SocialPreview, {
					imageUrl:    twitterPreviewImage,
					title:       twitterTitle || ogTitle || postTitle,
					description: twitterDesc || ogDescription,
					domain:      domain,
					variant:     twitterCard === 'summary_large_image' ? 'twitter-large' : '',
				})
			)
		);
	}

	/* ── TAB 3: Schema Tab ───────────────────────────────────────── */

	function SchemaTab(props) {
		const meta     = props.meta;
		const editPost = props.editPost;

		const schemaType = getMeta(meta, META.schemaType, '');
		const schemaData = getMeta(meta, META.schemaData, '');

		function updateMeta(key, value) {
			const update = {};
			update[key] = value;
			editPost.editPost({ meta: update });
		}

		/* Auto-generate default JSON-LD when type changes */
		function onSchemaTypeChange(val) {
			updateMeta(META.schemaType, val);

			/* Only auto-generate if schemaData is empty or was auto-generated */
			if (schemaData.trim() === '' || schemaData.indexOf('"@type"') !== -1) {
				let template = '';

				if (val && val !== 'none' && val !== '') {
					template = JSON.stringify({
						'@context': 'https://schema.org',
						'@type':    val,
					}, null, 2);
				}

				const dataUpdate = {};
				dataUpdate[META.schemaData] = template;
				editPost.editPost({ meta: dataUpdate });
			}
		}

		return el('div', { className: 'bs-seo-tab-content' },

			el(SelectControl, {
				label:    __('Schema Type', 'blazing-sun'),
				value:    schemaType,
				options: [
					{ label: __('None', 'blazing-sun'),          value: '' },
					{ label: 'WebPage',        value: 'WebPage' },
					{ label: 'Article',        value: 'Article' },
					{ label: 'BlogPosting',    value: 'BlogPosting' },
					{ label: 'FAQPage',        value: 'FAQPage' },
					{ label: 'HowTo',          value: 'HowTo' },
					{ label: 'Product',        value: 'Product' },
					{ label: 'Review',         value: 'Review' },
					{ label: 'Event',          value: 'Event' },
					{ label: 'LocalBusiness',  value: 'LocalBusiness' },
					{ label: 'Person',         value: 'Person' },
				],
				onChange: onSchemaTypeChange,
				help:     __('Select a Schema.org type for this page.', 'blazing-sun'),
			}),

			el('hr', { className: 'bs-seo-divider' }),

			el('h3', { className: 'bs-seo-section-heading' }, __('Custom Schema JSON-LD', 'blazing-sun')),

			el('div', { className: 'bs-seo-schema-preview' },
				el(TextareaControl, {
					label:    __('Schema Data', 'blazing-sun'),
					value:    schemaData,
					onChange: function (val) { updateMeta(META.schemaData, val); },
					rows:     10,
					help:     __('Enter valid JSON-LD schema data. Leave empty to use defaults.', 'blazing-sun'),
				})
			)
		);
	}

	/* ── TAB 4: Advanced Tab ─────────────────────────────────────── */

	function AdvancedTab(props) {
		const meta     = props.meta;
		const editPost = props.editPost;

		const robotsIndex     = getMeta(meta, META.robotsIndex, '');
		const robotsFollow    = getMeta(meta, META.robotsFollow, '');
		const robotsAdvanced  = getMeta(meta, META.robotsAdvanced, '');
		const breadcrumbHide  = getMeta(meta, META.breadcrumbHide, '');
		const sitemapExcluded = getMeta(meta, META.sitemapExcluded, '');

		function updateMeta(key, value) {
			const update = {};
			update[key] = value;
			editPost.editPost({ meta: update });
		}

		return el('div', { className: 'bs-seo-tab-content' },

			el('h3', { className: 'bs-seo-section-heading' }, __('Robots', 'blazing-sun')),

			el(SelectControl, {
				label:    __('Index', 'blazing-sun'),
				value:    robotsIndex,
				options: [
					{ label: __('Default (index)', 'blazing-sun'),   value: '' },
					{ label: __('Index', 'blazing-sun'),    value: 'index' },
					{ label: __('No Index', 'blazing-sun'), value: 'noindex' },
				],
				onChange: function (val) { updateMeta(META.robotsIndex, val); },
				help:     __('Controls whether search engines index this page.', 'blazing-sun'),
			}),

			el(SelectControl, {
				label:    __('Follow', 'blazing-sun'),
				value:    robotsFollow,
				options: [
					{ label: __('Default (follow)', 'blazing-sun'),   value: '' },
					{ label: __('Follow', 'blazing-sun'),    value: 'follow' },
					{ label: __('No Follow', 'blazing-sun'), value: 'nofollow' },
				],
				onChange: function (val) { updateMeta(META.robotsFollow, val); },
				help:     __('Controls whether search engines follow links on this page.', 'blazing-sun'),
			}),

			el(TextControl, {
				label:    __('Advanced Robots', 'blazing-sun'),
				value:    robotsAdvanced,
				onChange: function (val) { updateMeta(META.robotsAdvanced, val); },
				help:     __('Additional robots directives (e.g., noarchive, nosnippet, max-snippet:150).', 'blazing-sun'),
				placeholder: 'noarchive, nosnippet',
			}),

			el('hr', { className: 'bs-seo-divider' }),

			el('h3', { className: 'bs-seo-section-heading' }, __('Breadcrumbs', 'blazing-sun')),

			el(ToggleControl, {
				label:    __('Hide from Breadcrumbs', 'blazing-sun'),
				checked:  breadcrumbHide === 'on',
				onChange: function (checked) { updateMeta(META.breadcrumbHide, checked ? 'on' : ''); },
				help:     __('When enabled, this page will be hidden from the breadcrumb trail.', 'blazing-sun'),
			}),

			el('hr', { className: 'bs-seo-divider' }),

			el('h3', { className: 'bs-seo-section-heading' }, __('Sitemap', 'blazing-sun')),

			el(ToggleControl, {
				label:    __('Exclude from Sitemap', 'blazing-sun'),
				checked:  sitemapExcluded === 'on',
				onChange: function (checked) { updateMeta(META.sitemapExcluded, checked ? 'on' : ''); },
				help:     __('When enabled, this page will not appear in the XML sitemap.', 'blazing-sun'),
			})
		);
	}

	/* ── Main Sidebar Component ──────────────────────────────────── */

	function SeoSidebarPanel() {
		const meta = useSelect(function (select) {
			const postMeta = select('core/editor').getEditedPostAttribute('meta');
			return postMeta || {};
		}, []);

		const postTitle = useSelect(function (select) {
			return select('core/editor').getEditedPostAttribute('title') || '';
		}, []);

		const postSlug = useSelect(function (select) {
			return select('core/editor').getEditedPostAttribute('slug') || '';
		}, []);

		const postLink = useSelect(function (select) {
			return select('core/editor').getEditedPostAttribute('link') || '';
		}, []);

		const content = useSelect(function (select) {
			return select('core/editor').getEditedPostAttribute('content') || '';
		}, []);

		const blocks = useSelect(function (select) {
			return select('core/block-editor').getBlocks() || [];
		}, []);

		const editPost = useDispatch('core/editor');

		/* Site URL for social previews */
		const siteUrl = useSelect(function (select) {
			const site = select('core').getSite();
			return site ? site.url : '';
		}, []);

		/* Post URL for SERP preview */
		const postUrl = postLink || (siteUrl + '/' + postSlug + '/');

		/* Active tab state */
		const tabState     = useState('seo');
		const activeTab    = tabState[0];
		const setActiveTab = tabState[1];

		/* Tab definitions (bounded) */
		const TAB_DEFS = [
			{ name: 'seo',      label: __('SEO',      'blazing-sun') },
			{ name: 'social',   label: __('Social',   'blazing-sun') },
			{ name: 'schema',   label: __('Schema',   'blazing-sun') },
			{ name: 'advanced', label: __('Advanced', 'blazing-sun') },
		];

		const MAX_TABS = 10;
		const tabBtns  = [];
		let tabCount = 0;

		for (let t = 0; t < TAB_DEFS.length && tabCount < MAX_TABS; t++) {
			tabCount++;
			(function (def) {
				tabBtns.push(
					el('button', {
						key:       def.name,
						type:      'button',
						className: 'bs-seo-tab-btn' + (activeTab === def.name ? ' bs-seo-tab-btn--active' : ''),
						onClick:   function () { setActiveTab(def.name); },
					}, def.label)
				);
			})(TAB_DEFS[t]);
		}

		/* Active tab content */
		let tabContent = null;

		if (activeTab === 'seo') {
			tabContent = el(SeoTab, {
				meta:      meta,
				editPost:  editPost,
				postTitle: postTitle,
				postUrl:   postUrl,
				content:   content,
				blocks:    blocks,
			});
		} else if (activeTab === 'social') {
			tabContent = el(SocialTab, {
				meta:      meta,
				editPost:  editPost,
				postTitle: postTitle,
				siteUrl:   siteUrl,
			});
		} else if (activeTab === 'schema') {
			tabContent = el(SchemaTab, {
				meta:     meta,
				editPost: editPost,
			});
		} else if (activeTab === 'advanced') {
			tabContent = el(AdvancedTab, {
				meta:     meta,
				editPost: editPost,
			});
		}

		return el(
			Fragment,
			null,
			el(PluginSidebarMoreMenuItem, {
				target: SIDEBAR_NAME,
				icon:   'chart-line',
			}, __('SEO', 'blazing-sun')),
			el(PluginSidebar, {
				name:  SIDEBAR_NAME,
				title: __('SEO', 'blazing-sun'),
				icon:  'chart-line',
			},
				el('div', { className: 'bs-seo-sidebar' },
					el('div', { className: 'bs-seo-tabs' }, tabBtns),
					el('div', { className: 'bs-seo-tab-content' }, tabContent)
				)
			)
		);
	}

	/* ── Register Plugin ─────────────────────────────────────────── */
	registerPlugin('bs-seo-sidebar', {
		render: SeoSidebarPanel,
		icon:   'chart-line',
	});

})(window.wp);
