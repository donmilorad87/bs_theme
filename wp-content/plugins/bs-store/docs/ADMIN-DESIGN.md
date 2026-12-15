# BS Store admin — design audit against thirty bees, and the store's admin components

Audit of 2026-12-09. Every BS Store screen was opened at 1280 px next to the matching thirty bees 1.6 back-office screen
(`admin-dev/index.php?controller=…`), plus 375 px for ours. Screenshot pairs: `<scratchpad>/design/before/{tb,bs}/<key>.png`;
after the work: `<scratchpad>/design/after/`.

How to read the tables: **tb** = what thirty bees shows, **ours (before)** = what BS Store showed on the audit day,
**gap / decision** = what was built (component name in `code`), or why we keep ours. "Equal" means nothing to do.
"Better" means ours is deliberately kept, thirty bees' version is not copied.

## 1. Gaps every screen shares (fixed once, in the shared pieces)

| # | Element | thirty bees | ours (before) | gap / decision |
|---|---|---|---|---|
| G1 | Breadcrumb | "Section / Screen" above every title (`page-head` › `breadcrumb`) | none; only the highlighted nav tab | `Breadcrumb` printed by `navigation.php` under the store bar: *Store › Orders › Statuses*, `aria-label="Breadcrumb"`, current page `aria-current` |
| G2 | Page toolbar | big icon buttons top right: *Add new …*, *Export*, *Import*, *Help*, *Preview*, *Duplicate*, *Delete* | one text button *Add new* | `Ui\Toolbar::button()` — BS button with a dashicon in front; primary action orange, others outline; wraps at 375 px |
| G3 | List panel | the list sits in a white panel whose heading reads `COUNTRIES (244)` (title + count badge) with icon buttons on the right (add, refresh, export, SQL, filter toggle) | bare `wp-list-table` on the grey page; count only as "244 items" in the pager | list wrapped in a `.bs-admin-section` card, `h2` title + `Ui\Badge::count()`; *Export CSV* lives in the page toolbar instead of icon-only buttons (labelled buttons read better; SQL manager has no equivalent) |
| G4 | Column filter row | second header row with an input per text column, a `- / Yes / No` select per yes/no column, a select per list column, date-from/to on dates, *Search* button; Enter submits; *Reset* appears when a filter is set | one global search box (searches every text column at once) | `ListTable` prints the filter row inside `<thead>` (`bs-store-filters`): text → contains, yes/no and select → exact; *Search* + *Reset*; Enter submits (native, it is the list's GET form); filters survive sorting and paging. `ObjectModel::paginate()` got an additive `like` argument |
| G5 | Yes/no cells | green check / red cross, click to switch | the same blue dashicon for both states (a blue X for "no", a blue tick for "yes": readable only by shape) | `Ui\StatusIcon` — inline SVG, green check on a green tint / red cross on a red tint, the whole cell a link that switches it, `aria-label` says the state and what a click does |
| G6 | Row actions | visible *Edit* button + caret drop-down (*Delete*, *View*, *Duplicate*) at the row end; the row itself is clickable | *Edit / Delete* hidden until hover under the first column; first column not a link | `Ui\RowMenu` — visible *Edit* button + a `<details>` drop-down holding *Delete* and every action added through `bs_store_row_actions`; the first column links to the edit form. No JS, keyboard-usable |
| G7 | Bulk actions | checkbox column + *Bulk actions* drop-up: select all / unselect all, *Delete selected*, *Enable / Disable selection* | none on generic lists (orders and products had their own) | `ListTable` checkbox column + WordPress bulk select: *Delete*, and *Switch on / off: <column>* for each yes/no column; handled by `AdminController::handle_bulk()` (capability + `bulk-<slug>` nonce, every row through the model) |
| G8 | Pagination | page numbers with first/prev/next/last, *Display 20 / 50 / 100 / 300 / 1000* per page, "/ 244 result(s)" | WordPress pager, fixed 50 per page | per-page select (20 / 50 / 100 / 300) next to the pager, kept in the address (`per_page`) |
| G9 | Empty list | "No records found" row with an icon | "Nothing here yet." in a plain row | `Ui\EmptyState` — icon, sentence, and the *Add new* button inside the empty table |
| G10 | Form panels | fields grouped in panels, each with an icon + uppercase heading (*GENERAL*, *GIFT OPTIONS*) | one card holding every field | spec key `section` on a field: starts a new card with that heading. Order, product and customer preferences use it |
| G11 | Form footer | panel footer inside the card: *Cancel* left, *Save and stay* + *Save* right, icon buttons | a lone *Save* under the card | `.bs-store-form-footer` sticky at the bottom of the viewport: *Save* (primary), *Save and stay* on row forms, *Cancel* back to the list. `handle_save()` honours `bs_store_stay` |
| G12 | Prefix / suffix addons | input groups: `RSD (tax excl.) [0.00]`, `[10] %`, `[0.5] kg` | plain input; the unit is only in the help text | spec keys `prefix` / `suffix` → `Ui\FieldAddon::wrap()` (joined box, addon read by screen readers through `aria-describedby`) |
| G13 | Required fields | red `*` before the label, "* Required field" footnote | nothing until a save fails | `*` after the label of every field the model marks `required` (or spec `required`), `required` + `aria-required` on the input, footnote in the card |
| G14 | Help | label with dotted underline: hover shows the hint in a tooltip | hint always visible under the field | **better, kept**: always-visible help is readable on touch screens and by screen readers. The vertical rhythm was fixed instead (help sat 20 px under its field and 40 px above the next label) |
| G15 | Colour field | colour picker with the hex value (order and return statuses) | free text "#32CD32" | field type `color` → `<input type="color">`; lists show a swatch |
| G16 | Coloured status labels | status names drawn as labels in their own colour, white or black text picked for contrast | name + small dot (order list), plain text (statuses list) | `Ui\Badge::status()` — background = status colour, text colour chosen by WCAG contrast; list spec key `badge` (statuses, return statuses) and the order list/page |
| G17 | Alerts | `alert-info / -warning / -danger / -success` with a big round icon on the left | coloured text boxes without an icon; no info or warning variant in the shared CSS | `.bs-admin-notice--info / --warning` added; every notice gets an icon (CSS mask, no icon font) and a 4 px left rule |
| G18 | KPI row | 4 tiles above lists and on view pages: icon, title, sub-title (30 days / All time), coloured value | none | `Ui\Kpi::row()` + `Service\AdminKpis`; on Orders, Products, Customers and the order page |
| G19 | Image thumbnails | 45 px bordered thumbnails in lists | product list: borderless 60 px; carriers: 32 px inline | `.bs-store-thumb` — 48 px, 1 px border, rounded, white background, `object-fit: contain` |
| G20 | Tables at 375 px | thirty bees' lists turn into label/value cards | WordPress lists stack the cells with no labels (orders list was 9 unlabeled lines per order) | custom tables sit in `.bs-store-scroll` and scroll sideways inside the card; WordPress `ListTable` lists keep WordPress' own primary-column toggle |
| G21 | Navigation | dark side menu with sections and sub-items | dark store bar with drop-downs, current section in WordPress blue | **equal**, kept (owner's decision: one bar inside the page). At 375 px it wraps to 5 rows — left for later (a "Menu" disclosure) |
| G22 | Quick access / notifications | header counters for new orders, customers, messages; quick-access menu | none | **left out**: WordPress' admin bar holds global counters; a store counter belongs on the Store home page (later) |
| G23 | Multi-language flag selector | `en ▾` next to every translatable field | none | **not needed**: the store has no `_lang` tables, the theme translates at output |

## 2. Screen by screen

Only what differs from section 1 is listed. Shared gaps G1–G20 apply to every list or form screen.

### Catalog

| Screen | tb | ours (before) | gap / decision |
|---|---|---|---|
| Products list | KPI row (out of stock, avg. gross margin, purchased refs, disabled), "Filter by category" panel with tree, filter row, thumbnails, Edit ▾ (Preview, Duplicate, Delete), green ticks | WordPress list with bulk + category select, thumbnails, blue status ticks | KPIs (G18), thumbnails (G19), green/red status (G5). Filter row: kept the category select + search (product list has its own `ProductListTable`) |
| Product editor | left vertical tabs; toolbar *Preview, Duplicate, Product sales, Delete*; sections separated by rules; footer *Cancel / Save and stay / Save*; required `*` | left vertical tabs, *Back to list*; *Save* + *Save and stay* under the card | toolbar *View in shop*, *Duplicate*, *Delete* (G2); required marks on Name; form rhythm (G14) |
| Categories | tree with expand/collapse, KPI row (disabled, empty, top category, avg products) | own tree page (`categories.php`) | equal for the tree; KPIs left for later |
| Attributes, Features, Manufacturers, Suppliers, Tags, Attachments | standard lists + forms | `CrudScreen` | all of G3–G13 through the shared list/form |
| Monitoring | 4 panels (empty categories, products without combinations, disabled, no stock) each with a count badge | one page with tables | panel count badges: later |

### Orders

| Screen | tb | ours (before) | gap / decision |
|---|---|---|---|
| Orders list | KPI row (conversion, abandoned carts, avg order value, net profit per visit), filter row (ID, ref, new client, delivery country, customer, total, payment, status select, date range), status as coloured label, *View* button, *Bulk actions*, PDF icon | separate "Find orders" card with inline labels that wrap badly, dot + name status, no card around the table; at 375 px a 9-line unlabeled stack per order | KPIs (orders, sales, avg value, abandoned carts), filter card laid out as a field grid, `Badge::status`, table in a card with count badge, *View* button, horizontal scroll at 375 px |
| Order page | KPI row (date, total, messages, products); panels with icon + `XKBKNABJK` + `#1` badges; ⏮ ⏭ previous/next order; status history with the current status as a coloured bar; "No invoice / No delivery slip" grey labels; empty-state icon in Payment; warning alert with icon | cards, inline-label forms, coloured dots | KPI row, reference + id badges in the title, previous/next order buttons, history rows with `Badge::status`, empty states; boxes' inline forms laid out as a field grid |
| Invoices, Delivery slips, Credit slips | options panels + list | `documents.php` | alert icons (G17, through the shared notice style) |
| Merchandise returns | list with coloured status | own list | `Badge::status` |
| Statuses / Return statuses | names as coloured labels, icon column, green/red cells, *Add new order status* + *Add new return status* | hex text column, blue ticks for both states | `badge` spec + `color` field (G15/G16), G5 |
| Order messages | standard | `CrudScreen` | shared |

### Customers

| Screen | tb | ours (before) | gap / decision |
|---|---|---|---|
| Customers list | KPI row (customers, avg age, orders per customer, newsletter), filter row, gender icon, sales column, *View / Edit / Delete* | `CrudScreen` + *View* row action | KPIs (customers, orders per customer, newsletter, new in 30 days) through the new `kpis` spec key; G3–G9 |
| Customer view | panels with badges (orders count, carts, messages, vouchers), private note | cards | badges in card headings (later; the page is long and owned by Customers) |
| Addresses, Groups, Titles, Contacts | standard | `CrudScreen` | shared |
| Shopping carts | KPI row (conversion, abandoned, avg order value, net profit) | own list | later (KPIs) |
| Customer service | KPI row (pending threads, response time, messages per thread), status filters with counts | own page | later |
| Outstanding | standard list | own list | equal |

### Price rules, Payment, Shipping

| Screen | tb | ours (before) | gap / decision |
|---|---|---|---|
| Cart rules list | filter row, priority, code, quantity, expiration, status ticks | own list, *On / Off* text buttons | `StatusIcon` (click switches it) |
| Cart rule editor | one panel, horizontal tabs *Information / Conditions / Actions* with icons; *Generate* joined to the code field; footer *Cancel / Save and stay / Save* | vertical tabs left of the card; *Generate* a separate button; *Save* under the card | joined input group (G12 look), sticky footer with *Cancel* (G11). Vertical tabs kept: same as our product editor |
| Catalog price rules | standard list + form with currency/% addons | own list + form | later (own template; status icons and addons) |
| Payment | module list with logos | method list + per-method forms | equal |
| Carriers list | ID, logo thumbnail, delay, status ticks, free-shipping ticks, drag handle + position, Edit ▾ | logo inline 32 px, "Yes"/"No" text, plain position number | thumbnails (G19), `StatusIcon` for Enabled and Free, card + count, Edit menu. Drag-to-reorder: later |
| Carrier wizard | 4-step wizard with a numbered step bar, *Previous / Next / Finish* | the 4 steps as 4 stacked cards on one page | kept as 4 cards on one page (quicker to edit than a wizard); a step jump-bar and addons (kg / cm / currency) on ranges and sizes: later |
| Shipping preferences | handling charges with currency addon | plain inputs | addons (G12) |

### Localization, Preferences, Advanced parameters, Stock

| Screen | tb | ours (before) | gap / decision |
|---|---|---|---|
| Localization lists (zones, countries, states, currencies, taxes, tax rules) | filter row, *Assign to a new zone* bulk, red/green ticks, per-page 50 of 244 | WordPress list, blue ticks | shared G3–G9; "assign to zone" bulk action: later |
| Country / currency / tax forms | `%` addon on tax rate, required stars | plain | `suffix: %` on tax rate, required marks from the model (G13) |
| Preferences (General, Orders, Products, Customers, …) | one panel per group with icon heading and its own *Save* footer; currency addons; YES/NO switches | one card per screen, *Save* below, switches | sticky footer on all; Orders: *General* / *Gift options* cards and currency + "tax excl." addons. `section` / addons on the other preference screens: later (one spec line each) |
| Configuration information | 2-column panels with icon headings | cards | equal |
| Logs | filter row with severity select, coloured severity | own list | equal (has filters); severity badges later |
| CSV import | info alert with icon, warning alert listing caveats, *Available fields* side panel, *Download sample CSV files* panel list | inline sample links, plain checkboxes | *Sample files* side panel (link list + info alert); options as YES/NO switches. *Available fields* panel: later (the mapping step already lists them per column) |
| Webservice, Multistore | standard | own / `CrudScreen` | shared |
| Stock screens | lists with filters, coloured quantities | own lists | G17 alerts; rest equal |

## 3. Components

All styles are in `assets/css/store-admin.css`, one marked block per component. PHP helpers return escaped markup and
are unit-tested in `tests/php/AdminUiTest.php`. Colours use the store admin palette (WordPress admin blues for
selection, as the nav bar and the YES|NO switch already do) and the Blazing Sun tokens of `bs-admin.css`
(`--bs-primary` for the main action, `--bs-success` / `--bs-error` for states, `--bs-border` lines, 6/8/12 px radii).

| Component | thirty bees reference | BS design | Where |
|---|---|---|---|
| Breadcrumb | `page-head .breadcrumb` | 12 px muted trail under the store bar, `›` separators, last item dark | `templates/admin/navigation.php` |
| `Ui\Toolbar::button()` | `toolbar_btn` (`process-icon-*`) | BS outline button, dashicon 16 px before the label; `primary` = orange | every list header, product editor, order page |
| `Ui\Badge::count()` | `.badge` in `panel-heading` | grey pill, tabular digits | list card titles, order title |
| `Ui\Badge::status()` | `.label.color_field` | 3 px radius label, background = status colour, black or white text by contrast ratio | orders, order page, statuses, returns |
| `Ui\StatusIcon::html()` | `list_action_enable.tpl` (`icon-check` / `icon-remove`) | 24 px rounded square: green check on `#ecfdf5` / red cross on `#fef2f2`; link when it can be switched | every yes/no column, carriers |
| `Ui\RowMenu::html()` | `list_action_edit.tpl` + `btn-group` caret | *Edit* button joined to a ▾ `<details>` menu | `ListTable`, carriers, orders (*View*) |
| `Ui\Kpi::row()` | `helpers/kpi/kpi.tpl`, `_kpi.sass` | white card, up to 4 tiles: 40 px tinted icon square, title, sub-title, 20 px value in the tile's tone (blue / red / violet / green) | orders, products, customers, order page |
| `Ui\FieldAddon::wrap()` | `input-group-addon` | joined box: grey addon cell with the unit, input without inner radius | form fields with `prefix` / `suffix`; cart rule code + *Generate* |
| `Ui\EmptyState::html()` | `list_content` empty row with icon | centred 32 px icon, sentence, optional button | `ListTable::no_items()`, order page boxes |
| Filter row | `list_header.tpl` `tr.filter` | light blue-grey header row, small inputs, *Search* + *Reset* | `ListTable` |
| Sticky form footer | `panel-footer` | white bar stuck to the bottom of the viewport with a top shadow: *Save*, *Save and stay*, *Cancel* | `form.php` |
| Form sections | `panel-heading` with icon per `fieldset` | a new `.bs-admin-section` card per `section` key with its `h2` | `form.php` |
| Alerts | `.alert` + icon | `.bs-admin-notice--info / --warning / --success / --error` with mask icon and left rule | every screen |
| Thumbnails | `.img-thumbnail` | `.bs-store-thumb` | product list, carriers |
| Table scroll | `table-responsive-row` | `.bs-store-scroll`: horizontal scroll inside the card below 783 px | orders and other custom tables |

## 4. Spec keys (additive; `ScreensTest` checks them)

| Key | On | Effect |
|---|---|---|
| `prefix`, `suffix` | field | text before / after the input (`€`, `%`, `kg`); a closure is read only when the form is shown (default currency sign) |
| `required` | field | marks the field required even when the model does not |
| `section` | field | starts a new card with this heading before the field |
| `badge` | field shown as a list column | the cell is drawn as a coloured label; value = the column holding the colour |
| type `color` | field | colour picker; list shows a swatch |
| `kpis` | `CrudScreen` (constructor, named) | closure returning tiles for `Ui\Kpi::row()`, called only when the list is shown |

## 5. Left for later

- Drag-to-reorder positions (carriers, categories, attribute values): needs a position handler per model.
- Catalog price rules list/form, Monitoring badges, `section` + addons on the remaining preference screens.
- KPI rows on Categories, Carts, Customer service, Stock.
- Carrier range / size addons and per-step footer.
- Customer view badges; "Assign to a new zone" bulk on countries; log severity badges.
- Store bar at 375 px: collapse into a "Menu" disclosure.
- A notifications counter (new orders / messages) on the Store home page.

## 6. Preferences parity

Audit of 2026-12-09: every field of thirty bees' Preferences controllers. Field lists come from the live back office
(each controller opened read-only) and `controllers/admin/Admin*Controller.php` (hidden and conditional fields
included). **working** = existed and is read by code; **added** = new field, or an existing field that only stored
its value and is now obeyed; **not applicable** = left out, with the reason. Defaults of new settings:
`data/seeds/071_preferences_parity.sql`.

### AdminPreferences → General (`bs-store-preferences`)

| thirty bees field | our setting | status | note |
|---|---|---|---|
| PS_SSL_ENABLED | — | not applicable | HTTPS is the WordPress site address and the host |
| PS_TOKEN_ENABLE, TB_BO_FORCE_TOKEN | — | not applicable | every store form and link already carries a WordPress nonce |
| PS_ALLOW_HTML_IFRAME | BS_ALLOW_HTML_IFRAME | added | `Service\StoreHtml`: checked when a product, category, brand or supplier description is saved (as in thirty bees) |
| PS_USE_HTMLPURIFIER | — | not applicable | WordPress kses cleans descriptions |
| PS_PRICE_ROUND_MODE | BS_PRICE_ROUND_MODE | working | |
| PS_ROUND_TYPE | BS_ROUND_TYPE | working | |
| PS_DISPLAY_SUPPLIERS | BS_DISPLAY_SUPPLIERS | added | off: brand / supplier pages and lists are 404 and leave the sitemap |
| PS_DISPLAY_BEST_SELLERS | BS_DISPLAY_BEST_SELLERS | added | new page `/shop/best-sales/` (valid orders, most units first); in the sitemap |
| TB_GOOGLE_MAPS_API_KEY | BS_GOOGLE_MAPS_API_KEY | added | map on the new Our stores page |
| PS_MULTISHOP_FEATURE_ACTIVE | — | not applicable | Advanced Parameters → Multistore is always there |
| PS_SHOP_ACTIVITY | — | not applicable | only fed thirty bees' statistics survey |
| TB_EXPORT_FIELD_DELIMITER | — | not applicable | the store has no list CSV export yet; CSV import asks for its own separator |
| TB_DISPLAY_PDF_INLINE | BS_DISPLAY_PDF_INLINE | added | `PdfGenerator::send()` inline / attachment |
| PS_PRICE_DISPLAY_PRECISION | — (field removed) | not applicable | decimals are set per currency (Localization → Currencies); thirty bees no longer shows it either |

### AdminOrderPreferences → Orders (`bs-store-order-preferences`)

| thirty bees field | our setting | status | note |
|---|---|---|---|
| PS_ORDER_PROCESS_TYPE | BS_ORDER_PROCESS_TYPE | working | |
| PS_GUEST_CHECKOUT_ENABLED | BS_GUEST_CHECKOUT_ENABLED | working | |
| PS_STORE_CREDIT_GUEST | — | not applicable | store credit / gift-card balances (thirty bees 2025 `StoreCredit`) are not built; vouchers are cart rules |
| PS_DISALLOW_HISTORY_REORDERING | BS_DISALLOW_HISTORY_REORDERING | working | |
| PS_PURCHASE_MINIMUM | BS_PURCHASE_MINIMUM | working | |
| PS_SHIP_WHEN_AVAILABLE | BS_SHIP_WHEN_AVAILABLE | added | checkout checkbox → `cart.allow_seperated_package`; shown on the order page (with gift / recycled packaging) |
| PS_CONDITIONS, PS_CONDITIONS_CMS_ID | same | working | |
| PS_MAIL_EMAIL_MESSAGE | BS_MAIL_EMAIL_MESSAGE | added | contact of new order conversations; customers' order messages are emailed to it |
| PS_GIFT_WRAPPING, _PRICE, _TAX_RULES_GROUP | same | working | |
| PS_RECYCLABLE_PACK | BS_RECYCLABLE_PACK | working | |
| PS_ALLOW_MULTISHIPPING | — (field removed) | not applicable | hidden in thirty bees too; one order per address would need its own checkout |

### AdminPPreferences → Products (`bs-store-product-preferences`)

| thirty bees field | our setting | status | note |
|---|---|---|---|
| PS_CATALOG_MODE | BS_CATALOG_MODE | working | |
| PS_COMPARATOR_MAX_ITEM | — (field removed) | not applicable | no product comparison in the store |
| PS_NB_DAYS_NEW_PRODUCT | BS_NB_DAYS_NEW_PRODUCT | working | |
| PS_CART_REDIRECT | BS_CART_REDIRECT | added | `AddToCart.js` opens the cart after an item went in |
| PS_QTY_DISCOUNT_ON_COMBINATION | same | working | |
| PS_FORCE_FRIENDLY_PRODUCT | BS_FORCE_FRIENDLY_PRODUCT | added | product save remakes `link_rewrite` from the name |
| PS_PRODUCTS_PER_PAGE, _ORDER_BY, _ORDER_WAY | same | working | |
| PS_DISPLAY_QTIES | BS_DISPLAY_QTIES | added | "In stock (5 items)" (`ProductPresenter::with_quantity`) |
| PS_LAST_QTIES | BS_LAST_QTIES | working | |
| PS_DISPLAY_JQZOOM | — | not applicable | the product gallery is the theme's / store block's |
| PS_DISP_UNAVAILABLE_ATTR | same | working | |
| PS_ATTRIBUTE_CATEGORY_DISPLAY | BS_ATTRIBUTE_CATEGORY_DISPLAY | added | "Choose options" button on list cards |
| PS_ATTRIBUTE_ANCHOR_SEPARATOR | — (field removed) | not applicable | variant links are `#ipa=<id>`, no attribute anchors |
| PS_DISPLAY_DISCOUNT_PRICE | BS_DISPLAY_DISCOUNT_PRICE | added | quantity discount table shows the unit price or the saving |
| PS_SHOW_CONDITION | same | working | |
| PS_ORDER_OUT_OF_STOCK, PS_STOCK_MANAGEMENT, PS_ADVANCED_STOCK_MANAGEMENT, PS_PACK_STOCK_TYPE | same | working | 4 fields |
| PS_FORCE_ASM_NEW_PRODUCT | same | added | new products start with warehouses on |
| PS_DEFAULT_WAREHOUSE_NEW_PRODUCT | same | added | new product placed in that warehouse |

### AdminCustomerPreferences → Customers (`bs-store-customer-preferences`)

| thirty bees field | our setting | status | note |
|---|---|---|---|
| PS_REGISTRATION_PROCESS_TYPE | — (field removed) | not applicable | sign-up is the theme's (WordPress accounts); the address is asked at checkout |
| PS_ONE_PHONE_AT_LEAST | same | working | |
| PS_CART_FOLLOWING | same | added | off: a signed-in customer's earlier cart is not brought back (`CartService::resolve`) |
| PS_CUSTOMER_CREATION_EMAIL | — (field removed) | not applicable | the theme sends the sign-up / activation email |
| PS_PASSWD_TIME_FRONT | — (field removed) | not applicable | password reset is the theme's (rate-limited there) |
| PS_B2B_ENABLE | same | working | |
| PS_CUSTOMER_NWSL, PS_CUSTOMER_OPTIN | same | added | boxes shown / hidden in account details and guest checkout; a hidden box keeps the saved value |
| TB_CUSTOMER_FULL_FIRSTNAME | same | added | "J. Doe" in Orders and Carts lists when off |

### AdminCustomerServiceSettings / AdminCustomerThreads → Customer Service (`bs-store-customer-service`)

| thirty bees field | our setting | status | note |
|---|---|---|---|
| PS_CUSTOMER_SERVICE_SIGNATURE | same | added | pre-fills the reply box |
| PS_CUSTOMER_SERVICE_FILE_UPLOAD | — (field removed) | not applicable | the store has no contact form; contact forms are the theme's |
| PS_SAV_IMAP_URL, _PORT, _USER, _PWD, _DELETE_MSG, _CREATE_THREADS, _OPT_NORSH, _OPT_SSL, _OPT_VALIDATE-CERT, _OPT_NOVALIDATE-CERT, _OPT_TLS, _OPT_NOTLS | — | not applicable | 12 fields; needs the PHP imap extension and a cron poller (shared-hosting rule) |

### AdminThemes → Themes (`bs-store-themes`, new page)

| thirty bees field | our setting | status | note |
|---|---|---|---|
| PS_LOGO, PS_FAVICON, TB_SOURCE_FAVICON, TB_SOURCE_FAVICON_CODE | — | not applicable | WordPress Site Identity (linked); 4 fields |
| PS_LOGO_INVOICE | BS_PDF_LOGO | working | Orders → Document options (linked) |
| PS_LOGO_MAIL | BS_LOGO_MAIL | added | top of store emails (`templates/email/layout.php`) |
| PS_STORES_ICON | BS_STORES_ICON | added | marker on the stores map |

### AdminMeta → SEO & URLs (`bs-store-seo-urls`)

| thirty bees field | our setting | status | note |
|---|---|---|---|
| PS_REWRITING_SETTINGS | — | not applicable | WordPress permalinks; store URLs are always friendly |
| PS_ALLOW_ACCENTED_CHARS_URL | same | added | `Service\FriendlyUrl` for product and category friendly URLs; seeded on (Cyrillic shop) |
| PS_CANONICAL_REDIRECT | same | added | 0 none / 1 302 / 2 301 in `StorefrontController::redirect_to_canonical` |
| TB_EMIT_SEO_FIELDS | same | added | canonical + hreflang of store pages |
| TB_LANGUAGE_CODE_IN_URL | — | not applicable | the theme's language URLs |
| PS_HTACCESS_DISABLE_MULTIVIEWS, _MODSEC, robots, htaccess | — | not applicable | server files belong to WordPress / the host; 4 fields |
| domain, domain_ssl, uri | — | not applicable | WordPress site address; 3 fields |
| PS_ROUTE_product_rule, _category_rule, _manufacturer_rule, _supplier_rule | BS_ROUTE_*_rule | working | 4 fields; plus BS_STORE_BASE_SLUG |
| PS_ROUTE_layered_rule, _cms_rule, _cms_category_rule | — | not applicable | no layered module; CMS pages are WordPress pages; 3 fields |

### AdminDuplicateUrls → Duplicate URLs (`bs-store-duplicate-urls`, new page)

| thirty bees field | our setting | status | note |
|---|---|---|---|
| duplicate URL report | — | added | `Service\DuplicateUrlFinder`: products, categories, brands, suppliers, fixed store pages and WordPress pages under the store base; first row = the page visitors get |

### AdminCmsContent → CMS (`bs-store-cms`, new page)

| thirty bees field | our setting | status | note |
|---|---|---|---|
| CMS pages and categories | — | not applicable | WordPress pages (linked), parent pages for categories |
| PS_NAVIGATION_PIPE | — | not applicable | the theme draws the breadcrumb |

### AdminImages → Images

| thirty bees field | our setting | status | note |
|---|---|---|---|
| TB_IMAGE_EXTENSION | BS_IMAGE_EXTENSION | added | JPEG / PNG / WebP / AVIF, only formats the server's image editor writes; store sizes are saved in it (`Service\Images\ImageGenerator`) |
| TB_IMAGE_QUALITY | BS_IMAGE_QUALITY | added | quality of the store sizes only (WordPress' own sizes keep WordPress' quality) |
| TB_IMAGE_CONVERSION | BS_IMAGE_CONVERSION | added (adapted) | thirty bees: which source files to keep. Originals belong to the media library, so here: keep a JPEG/PNG copy of every store size; pages then print `<picture>` with the WebP/AVIF source and the copy as `<img>`; PDFs and emails use the copy |
| PS_IMAGE_GENERATION_METHOD | BS_IMAGE_GENERATION_METHOD | added | both sides / width / height decide the registered box (`ImageSizes::wp_sizes()`). thirty bees pads to the exact box with white; we fit without padding (CSS keeps the box) |
| PS_PRODUCT_PICTURE_MAX_SIZE | BS_PRODUCT_PICTURE_MAX_SIZE | added | refused for new images in the product editor (thirty bees' AdminProducts uses it too) and for customer pictures (personalisation) |
| PS_PRODUCT_PICTURE_WIDTH / _HEIGHT | BS_PRODUCT_PICTURE_WIDTH / _HEIGHT | added | size of the preview copy of a customer picture (`bs-store-customer`), shown on the order page; the original stays as sent. Not a limit on product images (thirty bees does not use them there either) |
| PS_HIGHT_DPI | BS_HIGHT_DPI | added | a `-2x` twin of every type, offered in `srcset` |
| TB_LAZY_LOAD | BS_LAZY_LOAD | added | `loading="lazy"` on store images; the main product image is always `eager` + `fetchpriority="high"`, the category banner `eager` |
| image types list (name, width, height, products / categories / manufacturers / suppliers / stores) | table `bs_store_image_type`, screen *Image types* | added | each type = WordPress size `bs-store-<name>`; seeded cart 80, small 98, medium 125, home 250, large 458, thickbox 800, category 870×217 with thirty bees' entity flags |
| image type aliases (`id_image_type_parent`) | *Use the size of* | added | an alias has no files, it shows its parent |
| scenes entity | — | not applicable | removed from thirty bees' storefront; no scenes here |
| Regenerate thumbnails (entity, type, erase previous) | *Regenerate and check images* | added | 20 images per batch, about 8 s per request, state in option `bs_store_image_regeneration`, progress bar, continues by itself, resumable after leaving the page; erase deletes only store files, never originals or files WordPress' own sizes use |
| Move images (old → new file system) | — | not applicable | images are media-library attachments, there is no `img/p/` tree to move |
| watermark / "no picture" images per language | — | not applicable / replaced | no watermark module; a neutral `assets/img/no-picture.svg` is drawn at the type's size when an image is not set or its file is missing |
| — | *Check images* report | new | lists deleted attachments, files missing on disk, formats the server cannot resize, and missing store sizes, with links to the product/category/brand/supplier/store |

### AdminStores → Store Contacts (`bs-store-contacts`) and Stores

| thirty bees field | our setting | status | note |
|---|---|---|---|
| PS_STORES_DISPLAY_FOOTER | same | added | "Our stores" link in the theme's footer menu |
| PS_STORES_DISPLAY_SITEMAP | same | added | stores page in the store sitemap |
| PS_STORES_SIMPLIFIED | same | added | list without the map |
| PS_STORES_CENTER_LAT, PS_STORES_CENTER_LONG | same | added | map centre (none: fit all stores); 2 fields |
| PS_SHOP_NAME, _EMAIL, _DETAILS, _ADDR1, _ADDR2, _CODE, _CITY, _COUNTRY_ID, _PHONE, _FAX | same | working | 10 fields (PDFs, emails) |
| PS_SHOP_STATE_ID | same | added | printed in the shop address of PDFs |
| store list | Stores screen | added | the stores were only stored; now shown on `/shop/stores/` (address, hours, picture, note, map) |

### AdminSearchConf → Search

| thirty bees field | our setting | status | note |
|---|---|---|---|
| PS_SEARCH_INDEXATION | — | not applicable | search reads the product tables directly (`Service\ProductSearch`); a saved product is found at once, there is nothing to index |
| PS_SEARCH_AJAX | BS_SEARCH_AJAX | added | first 10 products under the search box, keyboard-usable |
| PS_INSTANT_SEARCH | BS_INSTANT_SEARCH | added | the results list is swapped while the visitor types (unit-tested; the local results page has no search box) |
| PS_SEARCH_START | BS_SEARCH_START | added | find words inside other words |
| PS_SEARCH_END | BS_SEARCH_END | added | match the end of a word exactly |
| TB_SEARCH_SIMILAR | BS_SEARCH_SIMILAR | added | close matches (1 letter off for 4–5 letters, 2 for longer), only when nothing matches exactly |
| PS_SEARCH_INSTOCK | BS_SEARCH_INSTOCK | added | only products that can be ordered |
| PS_SEARCH_MINWORDLEN | BS_SEARCH_MINWORDLEN | added | |
| PS_SEARCH_BLACKLIST | BS_SEARCH_BLACKLIST | added | words separated by `\|` |
| PS_SEARCH_WEIGHT_PNAME, _REF, _SHORTDESC, _DESC, _CNAME, _MNAME, _TAG, _ATTRIBUTE, _FEATURE (9) | BS_SEARCH_WEIGHT_* | added | score = sum of the weights of the fields a word matches; 0 = field not searched (`Service\SearchScorer`) |
| aliases list | table `bs_store_alias`, screen *Search aliases* | added | misspelling → word, on/off; also in the webservice as `aliases` |

The store search covers store products only; the theme's site search (`includes/Search`, MySQL trigram index or
Elasticsearch) covers posts and pages and is unchanged.

### AdminMaintenance → Maintenance (`bs-store-maintenance`)

| thirty bees field | our setting | status | note |
|---|---|---|---|
| PS_SHOP_ENABLE | same | working | |
| PS_MAINTENANCE_IP | same | working | |

### AdminGeolocation → Geolocation

| thirty bees field | our setting | status | note |
|---|---|---|---|
| PS_GEOLOCATION_SERVICE | BS_GEOLOCATION_CLOUDFLARE + BS_GEOLOCATION_DB_FILE | added (adapted) | no geolocation modules: the country comes from Cloudflare's `CF-IPCountry` (only when switched on) or an installed DB-IP Lite / GeoLite2 Country `.mmdb` read by the pure-PHP `MmdbReader`; neither = off with a notice |
| PS_GEOLOCATION_ENABLED | BS_GEOLOCATION_ENABLED | added | |
| PS_GEOLOCATION_BEHAVIOR | BS_GEOLOCATION_BEHAVIOR | added | no catalogue (HTTP 403 page) / no ordering (cart and checkout refused server-side, cart kept) / + "can order" |
| PS_GEOLOCATION_NA_BEHAVIOR | BS_GEOLOCATION_NA_BEHAVIOR | added | default "all features" |
| PS_ALLOWED_COUNTRIES | BS_ALLOWED_COUNTRIES | added | checkbox grid of the store's countries; stored comma-separated |
| PS_GEOLOCATION_WHITELIST | BS_GEOLOCATION_WHITELIST | added | whole-number prefixes, exact addresses, CIDR, IPv6; invalid lines refused |
| — | BS_GEOLOCATION_AUTO_UPDATE | new | monthly DB-IP download by WP-cron, off by default |
| — | BS_GEOLOCATION_PRIVATE | new (Blazing Sun addition) | visitors on a private network: `unknown` (default, thirty bees: "country cannot be found" behaviour) / `skip` (not limited) / `public` (country of the network's public IPv4, asked from api.ipify.org, then ifconfig.me; 3 s timeout, kept in option `bs_store_geolocation_public_ip` for 24 h, a failed lookup retried at most every 10 min, only for private visitors while geolocation is on; none found = `unknown`). Screen: "Look up again" button |

Runtime: client IP from `REMOTE_ADDR` only; admins and the ERP webservice are never limited; an allowed visitor's
country becomes the default country of the request (tax/shipping estimates). While geolocation is active, store pages
send `DONOTCACHEPAGE` and are never written to the theme's static HTML cache (nginx serves cached files without PHP,
so a cached page would reach blocked visitors). DB-IP Lite is CC BY 4.0: "IP Geolocation by DB-IP" is linked on the
admin screen and on every store page that used it.

### AdminCustomCode → Custom Code (`bs-store-custom-code`, new page)

| thirty bees field | our setting | status | note |
|---|---|---|---|
| TB_CUSTOMCODE_METAS, TB_CUSTOMCODE_CSS, TB_CUSTOMCODE_JS | — | not applicable | Customizer Additional CSS, the theme's per-page Custom CSS / JS panel, GDPR cookie services (linked); 3 fields |
| TB_CUSTOMCODE_ORDERCONF_JS | BS_CUSTOMCODE_ORDERCONF_JS | added | `Service\OrderConversion`: thirty bees' variables, only on the order confirmation page, saved only by `unfiltered_html` users, held for statistics consent when GDPR is on |

**Totals (without Images, Search, Geolocation):** working 44 · added 33 · not applicable 50 (fields; IMAP counted as 12).

**Totals with Images (added 12, not applicable 3), Search (added 18, not applicable 1) and Geolocation (added 6):**
working 44 · added 69 · not applicable 54. New rows that thirty bees does not have (Check images report,
BS_GEOLOCATION_AUTO_UPDATE) are not counted.
