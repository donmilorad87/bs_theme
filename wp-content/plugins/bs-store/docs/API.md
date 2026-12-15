# BS Store API (headless)

Everything the theme's storefront can do — browse, search, cart, vouchers, sign in, addresses, checkout, pay, orders,
invoices — through JSON, for a separate website (Next.js, …) or a mobile app (Flutter, …). No cookies, no WordPress
nonce, no HTML needed.

- Base URL: `https://<site>/wp-json/bs-store-front/v1`
- Route index with every argument (types, limits, enums): `GET /wp-json/bs-store-front/v1`
- OpenAPI 3.1: `GET /wp-json/bs-store-front/v1/openapi.json` (paths and parameters generated from the routes; answers
  are described generically — the examples below show their shape)
- Switch: wp-admin → store → Advanced Parameters → **Store API**. Off (default): none of the routes marked *new* below
  exist, header authentication is refused, and the store works exactly as before.

## 1. Authentication

| What | How |
| --- | --- |
| Customer | `Authorization: Bearer <token>` — the theme's JWT from `POST /wp-json/blazing-sun-auth/v1/login`. Optional: without it the caller is a visitor. |
| Cart | `X-BS-Cart: <id_cart>:<key>` — returned by every cart answer as the body field `cart_token` **and** the response header `X-BS-Cart`. Store it and send it on every request. It may change (after sign-in the customer's own cart is used): always keep the last value received. An empty value means "no cart yet". |
| CSRF | A request that carries **no browser cookie** (no WordPress login cookie, no `bs_store_cart` cookie) needs no nonce. A request with one of those cookies needs `X-WP-Nonce` (that is the theme's own storefront). Rule table below. |

| Request | Nonce needed | Result without nonce |
| --- | --- | --- |
| headers only (Bearer and/or X-BS-Cart, or nothing) | no | allowed |
| browser cookie (login or cart) | yes | 403 `bs_store_bad_nonce` |
| cookie + headers | yes | 403 `bs_store_bad_nonce` |
| switch off, anything | yes | 403 `bs_store_bad_nonce` |

Apps must not store or send back cookies (the login route sets WordPress cookies too; Dart's `http` package ignores
them, which is what you want). A browser app on another origin calls with `credentials: 'omit'`.

The token is checked with the theme's own check (`BlazingSun\Services\JwtAuth::jwt_permission_check`): signature,
expiry, and that the password has not changed since it was issued. The theme must be active and its JWT secret set
(wp-admin → Blazing Sun Theme → JWT Auth). The theme has no refresh route: when a token expires (`401
bs_jwt_invalid`), log in again. A WordPress user becomes a store customer on the first store call with its token.

### Sign-up / sign-in sequence

1. `POST /wp-json/blazing-sun-auth/v1/register` `{username, email, password, password_confirm, first_name?, last_name?}`
2. The customer gets a 6-digit code by email → `POST /wp-json/blazing-sun-auth/v1/verify-activation` `{email, code}`
3. `POST /wp-json/blazing-sun-auth/v1/login` `{username_or_email, password}` → `data.token`
4. Every store call: `Authorization: Bearer <token>` (keep sending `X-BS-Cart` too: a visitor's cart is merged into the
   customer's cart on the first call after sign-in, and the answer carries the customer's cart token).

Password reset: the theme's `forgot-password` / `verify-reset-code` / `reset-password`. Email and password changes:
the theme's `profile/*` routes (they accept the same Bearer token).

### CORS

Only for this namespace: `Access-Control-Allow-Origin` is sent only for origins listed in **Websites allowed to call the
API** (`BS_API_ALLOWED_ORIGINS`, one per line, exact scheme + host + port, never `*`), never with
`Allow-Credentials`. Allowed request headers: `Authorization, Content-Type, X-BS-Cart, X-WP-Nonce`; exposed:
`X-BS-Cart, X-WP-Total, X-WP-TotalPages`. Preflight (`OPTIONS`) is answered by WordPress. Mobile apps are not browsers
and need no listing.

### Rate limits

Per signed-in user, else per IP address, per minute: 120 changes (every POST / PUT / DELETE), 60 searches
(`/search/suggest`); guest tracking 10 tries per 15 minutes. Over the limit: `429 bs_store_too_many`. Shop managers are
not limited.

## 2. Errors

Every error is WordPress' REST error:

```json
{"code": "bs_store_invalid", "message": "This postcode does not match the format of the country.",
 "data": {"status": 422, "errors": {"delivery_postcode": "This postcode does not match the format of the country."}}}
```

| status | code | when |
| --- | --- | --- |
| 400 | `rest_invalid_param`, `rest_missing_callback_param` | argument fails its declared type / limits (`data.params` per argument) |
| 400 | `bs_store_return_url` | `return_url` not on the allow-list |
| 401 | `bs_store_login`, `bs_jwt_invalid`, … | not signed in / bad or expired token |
| 403 | `bs_store_bad_nonce` | cookie request without a valid nonce |
| 403 | `bs_store_no_account` | guest or deleted customer on an account route |
| 404 | `bs_store_not_found`, `bs_store_not_allowed`, `rest_no_route` | missing, hidden, or another customer's row |
| 422 | `bs_store_invalid` | a form was refused; `data.errors` = field → message |
| 429 | `bs_store_too_many` | rate limit |

The form routes `POST /checkout/<action>` and `POST /account/<action>` keep their old body `{ok, errors, redirect}`
(the storefront reads it); for an app (no cookie, no nonce) a refused form additionally gets status 422 and the
`code` / `message` / `data` keys above.

## 3. Catalogue (*new*, GET, cached)

Common query arguments: `lang` (the theme's language code, e.g. `en`; shop texts written as `bs_translate('KEY')` are
returned in that language), and on lists `page` (from 1) and `per_page` (1–100, default 20). Lists send `X-WP-Total`
and `X-WP-TotalPages`. Prices are the caller's: a signed-in customer's group, else the visitors' group; the shop's
default country and currency (the store sells in one currency). Hidden things never appear: disabled products,
visibility "none" (and "search" outside a search), products with no enabled category the caller's groups may see,
disabled categories or categories not open to the caller's groups, disabled brands/suppliers. Answers are kept for 5
minutes in the theme's REST cache (per arguments, language and caller) and cleared when the catalogue changes.

| Route | Arguments | Answer |
| --- | --- | --- |
| `/config` | – | shop, currency, shipping countries, price display, checkout options, feature switches, languages, image sizes, home category |
| `/categories` | `parent` (0 = Home), `tree` (bool) | subcategories; with `tree=true` each has `children` |
| `/categories/{id}` | – | category + `children` |
| `/products` | `category`, `manufacturer`, `supplier`, `q`, `on_sale`, `new`, `price_min`, `price_max` (base price before tax and discounts), `features[]` (feature value ids, all required), `attributes[]` (attribute ids), `sort` (`position`, `name:asc`, `name:desc`, `price:asc`, `price:desc`, `date_add:desc`, `date_add:asc`) | product cards |
| `/products/{id}`, `/products/slug/{slug}` | – | full product |
| `/manufacturers`, `/suppliers` | paging | list |
| `/manufacturers/{id}`, `/suppliers/{id}` | – | with description and SEO fields (their products: `/products?manufacturer={id}`) |
| `/countries` | – | enabled countries: `shipping`, `needs_state`, `needs_postcode`, `postcode_format`, `postcode_pattern` (regex), `needs_identification_number`, `states` |
| `/search/suggest` | `q` (≥ 2 chars) | up to 8 `{id, name, slug, url, image, price}` (not cached, rate limited) |

Product card (`GET /products`):

```json
{"id": 991103, "name": "API Test Mug", "slug": "api-test-mug", "url": "https://local.wordpress.com/shop/api-test-mug/",
 "image": null,
 "price": {"show": true, "amount": 10, "formatted": "10,00 €", "regular_amount": 10, "regular_formatted": "10,00 €",
           "reduction": "", "tax_included": true},
 "on_sale": false, "is_new": true, "has_combinations": false, "minimal_quantity": 1,
 "availability": {"state": "in_stock", "text": "In stock", "orderable": true}, "can_add": true}
```

`image` (and every entry of `images`): `{"id": 12, "alt": "…", "sizes": {"thumbnail": {"url", "width", "height"},
"medium": {…}, "large": {…}, "full": {…}}, "types": {"cart": {"url", "width", "height", "mime", "sources":
{"image/webp": "<srcset>"}}, "home": {…}, "large": {…}, "thickbox": {…}, …}, "cover": true}` or `null`. `types` holds
every store image type (Preferences → Images → Image types): pick the one closest to the space you draw; `width`/`height`
are the real pixel size of that file, `url` is the JPEG/PNG (or the chosen format when no copy is kept), `sources` the
WebP/AVIF files when made. A missing file gives no entry. `price.amount` is `null` when the shop hides
prices (`show: false`). `availability.state`: `in_stock | last_items | backorder | out_of_stock | unavailable`.

Full product (`GET /products/{id}`) keys: `id, name, slug, url, reference, condition {value,label}, description_short,
description` (shop HTML), `images[], price, availability, minimal_quantity, online_only, on_sale, can_buy,
customizable, customization_fields [{id, type: file|text, required, name}], quantity_discounts [{quantity, price,
saving}], features [{name, value}], attachments [{name, description, url, size}], pack [{name, url, quantity}],
accessories` (cards), `attribute_groups [{id, name, type: select|radio|color, values [{id, name, color}]}],
default_combination, combinations [{id, attributes: [attribute ids], reference, price {…}, images: [media ids],
availability, minimal_quantity}], manufacturer {name, url} | null, breadcrumb [{label, url}], seo {meta_title,
meta_description, canonical}`. Never included: wholesale price, supplier reference, stock quantity, internal notes.

## 4. Cart

All cart routes answer with the cart (and `cart_token` / `X-BS-Cart` for an app). Changes report problems in
`errors` (a list of texts) with status 200 — e.g. a quantity above the stock is lowered and explained.

| Route | Body |
| --- | --- |
| `GET /cart` | – |
| `POST /cart/items` | `{id_product, id_product_attribute?, quantity?}` |
| `PUT /cart/items/{id_product}-{id_product_attribute}` | `{quantity}` (0 removes) |
| `DELETE /cart/items/{id_product}-{id_product_attribute}` | – |
| `GET /cart/carriers` | – (adds `carriers`) |
| `PUT /cart/carrier` | `{id_carrier}` |
| `POST /cart/vouchers` | `{code}` |
| `DELETE /cart/vouchers/{id_cart_rule}` | – |

```json
{"count": 1, "is_virtual": false,
 "items": [{"key": "991103-0", "id_product": 991103, "id_product_attribute": 0, "name": "API Test Mug", "attributes": "",
            "image": "", "url": "…", "quantity": 1, "minimal_quantity": 1, "unit_price": 10,
            "unit_price_formatted": "10,00 €", "total": 10, "total_formatted": "10,00 €", "available": true,
            "customizations": []}],
 "totals": {"products": 10, "discounts": 0, "shipping": 0, "wrapping": 0, "tax": 0, "total": 10,
            "products_formatted": "10,00 €", "…": "…"},
 "prices_include_tax": true, "errors": [],
 "vouchers": [{"id_cart_rule": 17, "name": "API10", "code": "APITEST10", "value_formatted": "2,00 €"}],
 "cart_token": "31:xE5MYPO8fyEkMdo0ltMUlpNE2QPd74i8"}
```

## 5. Checkout

`GET /checkout` (*new*) — the whole state:

```json
{"step": "payment", "flow": "five_steps",
 "done": {"summary": true, "login": true, "address": true, "shipping": true, "payment": false},
 "missing": [{"code": "tos", "message": "Please accept the terms of service."}],
 "can_place": true,
 "cart": {"…": "the cart"}, "vouchers": [], "offers": [], "cart_errors": [],
 "customer": {"name": "Api Guest", "email": "api-guest@example.com", "is_guest": true},
 "signed_in": false, "guest_enabled": true,
 "addresses": {"saved": [{"id": 32, "alias": "Home", "lines": ["Api Client", "Main 2", "10115 Berlin", "Germany"]}],
               "id_delivery": 31, "id_invoice": 31, "same_address": true,
               "delivery": {"alias": "Home", "firstname": "Api", "…": "…"}, "invoice": {"…": "…"},
               "b2b": false, "phone_required": true},
 "carriers": [{"id_carrier": 1, "name": "In-store pickup", "delay": "Pick up in-store", "price": 0,
               "price_formatted": "0,00 €", "selected": true, "…": "…"}],
 "gift": {"offered": false, "price": "", "checked": false, "message": ""},
 "recyclable": {"offered": false, "checked": false},
 "payment_methods": [{"id": "cashondelivery", "title": "Cash on delivery",
                      "description": "Pay the courier in cash when the parcel arrives."}],
 "terms": {"required": true, "url": ""}, "note": ""}
```

`missing` codes, in order: `empty, stock, minimum, customer, address, carrier, tos` (`tos` = send `tos: true` with
the order). `payment_methods` is filled once every step before payment is complete. `addresses.delivery` / `invoice`
are a guest's current values (null for a customer: use `saved`).

Steps (`POST /checkout/<action>`, JSON body; same routes as the storefront):

| action | body |
| --- | --- |
| `guest` | `{email, firstname, lastname, newsletter?, optin?}` — only when `guest_enabled`; not when signed in |
| `address` | `{delivery: {alias, firstname, lastname, company, vat_number, address1, address2, postcode, city, id_country, id_state, dni, phone, phone_mobile, other}, invoice?: {…}, same_address: 1}` — guest, or a customer adding new ones |
| `addresses` | `{id_address_delivery, id_address_invoice?, same_address?}` — a customer's saved addresses |
| `shipping` | `{id_carrier, gift?, gift_message?, recyclable?}` |
| `voucher_add` / `voucher_remove` | `{code}` / `{id_cart_rule}` |
| `order` | `{payment_method, tos: true, message?, return_url?}` |

`POST /checkout/order` answer, besides `{ok, errors, redirect}`:

- `{"status": "placed", "order": {"id", "key", "reference", "confirmation_url", "invoice_url", "state", "lines",
  "totals", "delivery_address", "invoice_address", "carrier", "tracking_number", "tracking_url", "payment", "date",
  …}, "instructions": {"text": "Please have 18,00 € ready to pay the courier when your parcel arrives.", "details": []}}`
- `{"status": "redirect", "url": "https://checkout.stripe.com/…"}` — open it (browser / in-app web view)
- `{"status": "pending"}` — waiting for the gateway
- `{"status": "error"}` with `errors` (422 for an app)

**Return to the app after a hosted payment page:** send `return_url` with the order (e.g. `myshop://checkout/done` or
`https://app.example.com/return/`). It must start with an entry of **Return addresses after payment**
(`BS_API_RETURN_URLS`) and the entry must end where a path / query starts (`https://a.test` does not allow
`https://a.test.evil.example`); otherwise `400 bs_store_return_url` and nothing happens. After paying, the gateway
sends the customer to the store, which redirects to
`<return_url>?status=placed|pending|failed&id_order=…&key=…`. Then call `GET /orders/confirmation`. (A customer who
cancels on the gateway page goes back to the shop's web cart: the payment methods' cancel address is not per request.)

`GET /orders/confirmation?id_order=&key=` (*new*) — the order (same shape as `order` above) and `instructions`; 404
for a wrong key. `POST /guest-tracking {reference, email}` (*new*) — a guest's order with `history` and `messages`;
403 for an order of a registered customer (they sign in).

## 6. My account (*new*; Bearer, or cookie + nonce; never a guest)

Web pages of the account: with the Blazing Sun theme they are sections of its profile page —
`/profile/orders/`, `/profile/orders/{id}/`, `/profile/addresses/`, `/profile/addresses/new/`, `/profile/addresses/{id}/`,
`/profile/identity/`, `/profile/credit-slips/`, `/profile/returns/`, `/profile/vouchers/` (with the language prefix, e.g.
`/en/profile/orders/`), so the `url` fields below point there. The old `/shop/my-account/…` addresses answer 301 to them.
Without the theme's profile page the store's own `/shop/my-account/…` pages are used. The routes below do not change.

| Route | Body / arguments | Answer |
| --- | --- | --- |
| `GET /account` | – | `{id, email, b2b, genders, id_gender, firstname, lastname, birthday, newsletter, optin, company, siret, ape, website}` |
| `PUT /account` | any of those fields (others keep their value) | same |
| `GET /account/addresses` | – | `[{id, alias, firstname, …, id_country, id_state, …, lines}]` |
| `POST /account/addresses` | address fields (`id_country` required) | 201 + address |
| `PUT /account/addresses/{id}` | all address fields | address — an address already used by an order is kept for that order, so the answer may carry a **new id** |
| `DELETE /account/addresses/{id}` | – | `{deleted: true}` |
| `GET /account/orders` | paging | `[{id, reference, date, total, payment, state, url, invoice}]` |
| `GET /account/orders/{id}` | – | order with `lines, totals, addresses, carrier, tracking_number, tracking_url, history, messages, returnable [{id_order_detail, name, max}], reorder, documents {invoice}` |
| `POST /account/orders/{id}/messages` | `{message}` | the order |
| `POST /account/orders/{id}/reorder` | – | the cart (with `cart_token`) |
| `GET /account/returns` | – | returns |
| `POST /account/returns` | `{id_order, quantities: {"<id_order_detail>": qty}, question?}` | returns |
| `GET /account/credit-slips` | – | `[{id, reference, url, date, amount, pdf}]` |
| `GET /account/vouchers` | – | `[{id_cart_rule, name, code, description, date_to}]` |

Another customer's order or address id answers 404, always. Invoice / credit slip PDFs are opened with the order key
in the link (no sign-in needed), e.g.
`https://<site>/wp-admin/admin-post.php?action=bs_store_invoice_pdf&id_order=16&key=…`; `invoice` is `""` until the
shop has made the invoice.

## 7. Call sequences (run against the local site)

`C="curl -sk --resolve local.wordpress.com:443:127.0.0.12"`, `B=https://local.wordpress.com/wp-json/bs-store-front/v1`.
No cookie jar, no nonce.

### Visitor → cart → guest checkout → cash on delivery → confirmation

```bash
$C "$B/config"
$C "$B/products?per_page=5"                       # X-WP-Total: 1
$C "$B/products/slug/api-test-mug"
$C -H 'Content-Type: application/json' -d '{"id_product":991103,"quantity":2}' "$B/cart/items"
#  → header  X-BS-Cart: 28:hSIoC0yQb22Xf0g2NsblkcTWcdM6vpSG   (also body.cart_token; no Set-Cookie)
T=28:hSIoC0yQb22Xf0g2NsblkcTWcdM6vpSG
H=(-H "X-BS-Cart: $T" -H 'Content-Type: application/json')
$C "${H[@]}" -d '{"code":"APITEST10"}' "$B/cart/vouchers"          # vouchers[0].value_formatted "2,00 €", total 18
$C "${H[@]}" "$B/checkout"                                         # missing: customer, address, carrier, tos
$C "${H[@]}" -d '{"email":"api-guest@example.com","firstname":"Api","lastname":"Guest"}' "$B/checkout/guest"
$C "${H[@]}" -d '{"delivery":{"alias":"Home","firstname":"Api","lastname":"Guest","address1":"Main 1","postcode":"10115","city":"Berlin","id_country":1,"phone":"123"},"same_address":1}' "$B/checkout/address"
$C "${H[@]}" -d '{"id_carrier":1}' "$B/checkout/shipping"
$C "${H[@]}" "$B/checkout"                                         # missing: tos; payment_methods: cashondelivery
$C "${H[@]}" -d '{"payment_method":"cashondelivery","tos":1,"message":"Ring twice","return_url":"myshop://checkout/done"}' "$B/checkout/order"
#  → {"ok":true,…,"status":"placed","order":{"id":15,"key":"aoBw…","reference":"AJVVEGRQV",…},
#     "instructions":{"text":"Please have 18,00 € ready to pay the courier when your parcel arrives.","details":[]}}
$C "$B/orders/confirmation?id_order=15&key=aoBwFz5PJFerlAVYJ0S0dbyMvX0pMqlD"
$C -H 'Content-Type: application/json' -d '{"reference":"AJVVEGRQV","email":"api-guest@example.com"}' "$B/guest-tracking"
```

### Register → login → checkout → orders → invoice

```bash
A=https://local.wordpress.com/wp-json/blazing-sun-auth/v1
$C -H 'Content-Type: application/json' -d '{"username":"apiclient1","email":"api-client1@example.com","password":"…","password_confirm":"…"}' "$A/register"
$C -H 'Content-Type: application/json' -d '{"email":"api-client1@example.com","code":"123456"}' "$A/verify-activation"
TK=$($C -H 'Content-Type: application/json' -d '{"username_or_email":"apiclient1","password":"…"}' "$A/login" | jq -r .data.token)
H=(-H "Authorization: Bearer $TK" -H 'Content-Type: application/json')
$C "${H[@]}" "$B/account"                                          # customer 23 created on this first call
$C "${H[@]}" -d '{"alias":"Home","firstname":"Api","lastname":"Client","address1":"Main 2","postcode":"10115","city":"Berlin","id_country":1,"phone":"555"}' "$B/account/addresses"   # 201, id 32
$C "${H[@]}" -d '{"id_product":991103,"quantity":1}' "$B/cart/items"   # cart_token 29:…
$C "${H[@]}" -d '{"id_address_delivery":32,"same_address":1}' "$B/checkout/addresses"
$C "${H[@]}" -d '{"id_carrier":1}' "$B/checkout/shipping"
$C "${H[@]}" -d '{"payment_method":"cashondelivery","tos":true}' "$B/checkout/order"     # status placed, order 16
$C "${H[@]}" "$B/account/orders"                                   # X-WP-Total: 1
$C "${H[@]}" "$B/account/orders/16"                                # documents.invoice once invoiced
$C -o invoice.pdf "https://local.wordpress.com/wp-admin/admin-post.php?action=bs_store_invoice_pdf&id_order=16&key=…"   # 200 application/pdf
$C "${H[@]}" "$B/account/orders/15"                                # another customer's order → 404
```

## 8. Flutter / Dart notes

```dart
final storage = const FlutterSecureStorage();

Future<http.Response> store(String method, String path, {Object? body}) async {
  final token = await storage.read(key: 'jwt');
  final cart = await storage.read(key: 'cart');
  final res = await http.Request(method, Uri.parse('$base/wp-json/bs-store-front/v1$path'))
    ..headers.addAll({
      'Content-Type': 'application/json',
      if (token != null) 'Authorization': 'Bearer $token',
      if (cart != null && cart.isNotEmpty) 'X-BS-Cart': cart,
    })
    ..body = body == null ? '' : jsonEncode(body);
  final response = await http.Response.fromStream(await http.Client().send(res));
  final newCart = response.headers['x-bs-cart'];          // header names are lower case in Dart
  if (newCart != null) await storage.write(key: 'cart', value: newCart);
  if (response.statusCode == 401) await storage.delete(key: 'jwt');   // sign in again
  return response;
}
```

- Keep the token and cart token in secure storage; drop the cart token after a placed order (the next add creates a
  new cart). Never send cookies.
- For Stripe / PayPal open `url` with `url_launcher` (external browser or Custom Tab) and handle the `return_url` deep
  link (`app_links` / `uni_links`), then call `/orders/confirmation`. List the deep link prefix in the store settings.

## 9. Booking (BS Booking add-on)

Present only while the BS Booking plugin and its switch (Blazing Sun Theme → Add-ons → BS Booking) are on. A bookable
product is sold as times, not as a quantity in stock. Same rules as the cart routes: reading needs nothing (or a valid
bearer token); a change needs the REST nonce (browser) or, with the headless API on, a token / `X-BS-Cart`.

| Route | Body / query |
| --- | --- |
| `GET /booking/{id_product}/availability` | `?from=Y-m-d&to=Y-m-d` (default today + 13 days, at most 42 days) |
| `POST /booking/cart` | `{id_product, start, duration}` — `start` ISO 8601 **with offset** (copy it from the availability answer), `duration` in minutes |

```json
{"id_product": 991124, "timezone": "Europe/Belgrade",
 "duration": {"mode": "fixed", "min": 120, "max": 120, "step": 15}, "price_unit": "booking",
 "days": [{"date": "2026-12-14", "starts": [{"start": "2026-12-14T12:15:00+01:00", "time": "12:15", "max": 120}]}]}
```

- `max` is the longest free length from that start. With `mode: "range"` the customer may pick `min`, `min + step`, …
  up to `min(max_of_duration, max)`.
- `POST /booking/cart` answers with the whole cart (section 4). A taken time gives status 200 with
  `errors: ["This time is no longer free. Please choose another one."]`. Each booking adds a personalisation
  (`customizations: [{"name": "Booking", "value": "Mon 14 Dec 2026, 10:00–12:00"}]`) to the product's cart line; the
  line's `quantity` is the number of price units (1 per booking, or hours / time steps).
- The time is held for the product's "time kept in a cart" minutes. `PUT /cart/items/…` cannot change a booking line's
  quantity and `POST /cart/items` cannot add a bookable product (both answer with an error); `DELETE /cart/items/…`
  removes the line and frees its times. A hold that ran out stops the checkout: remove the line and book again.
- Placing the order confirms the bookings and adds the times to the order line names (emails, invoice, account
  orders). Cancelled, refunded or payment-error orders free the times.

## 10. Marketplace (BS Marketplace add-on)

Present only while the BS Marketplace plugin and its switch (Blazing Sun Theme → Add-ons → BS Marketplace) are on.
Registered users open their own shop; a seller's product is a normal store product, so the catalogue, cart and checkout
routes above work for it unchanged (one cart, one order, the store's payment methods). Same rules as the other routes:
reading needs nothing (or a valid bearer token); a change needs the REST nonce (browser) or, with the headless API on,
a token. Seller routes never answer for a guest (`401 bs_store_login`) or a user without a shop (`403
bs_store_mp_no_shop`); changes need an open shop (`403 bs_store_mp_closed`), except `PUT /seller/me`. **Another
seller's product or order answers `404 bs_store_mp_not_found`, exactly like a missing one.** Invalid fields:
`400 bs_store_mp_invalid` with `data.fields` = `{field: message}`.

| Route | Who | Body / query | Answer |
| --- | --- | --- | --- |
| `GET /sellers` | anyone | `page`, `per_page` (≤ 100) | open shops `[{id, slug, name, description, logo, banner, url}]`, `X-WP-Total` |
| `GET /sellers/{id or slug}` | anyone | – | one open shop (no contact, address or payout details) |
| `GET /sellers/{id}/products` | anyone | `page`, `per_page` | the store's product cards the caller's customer groups may see |
| `POST /seller/apply` | signed in | shop fields (below); multipart for `logo`, `banner` | 201 + own shop |
| `GET /seller/me` | seller | – | own shop + `email, phone, address, city, postcode, id_country, payout_method, payout_details, status, status_reason, balance` |
| `PUT /seller/me` | seller | every shop field | own shop |
| `GET /seller/products` | seller | – | own products (as below) |
| `POST /seller/products` | open shop | product fields (below); multipart for `images[]` | 201 + product (+ `errors` of images or combinations that were not saved) |
| `GET /seller/products/{id}` | seller | – | `{id, name, description_short, description, id_category, price, id_tax_rules_group, quantity, active, live, type, status, status_reason, combinations [{id, attributes, price, quantity}], images [{id, url, cover}], url}` |
| `PUT /seller/products/{id}` | open shop | every product field | product |
| `DELETE /seller/products/{id}` | open shop | – | `{result: "deleted"}`, or `"disabled"` when the product was already ordered |
| `GET /seller/orders` | seller | – | own order parts, newest first |
| `GET /seller/orders/{id_order}` | seller | – | `{id_order, reference, date, status, tracking, buyer, address [lines], lines [{name, quantity, total, rate, commission, earning, refunded}], shipping, commission, earning, refunded}` — only the seller's lines |
| `POST /seller/orders/{id_order}/ship` | open shop | `{tracking}` (optional) | the order part; the customer is emailed |
| `GET /seller/payouts` | seller | – | `{balance {pending, available, paid, earned}, payouts [{id, amount, date, reference, note}]}` |

- Shop fields: `shop_name` (required), `slug` (3–64 of `a-z 0-9 -`; empty = made from the name), `description`
  (HTML), `email` (required), `phone`, `address`, `city`, `postcode`, `id_country`, `payout_method` (`bank` |
  `paypal`), `payout_details` (PayPal: the account's email).
- Product fields: `name` (required), `id_category` (a category the shop opened to sellers), `price` (without tax),
  `id_tax_rules_group` (0 = none), `quantity` (simple products), `active` (`1` shows it), `type` (`standard` |
  `virtual`, as the shop allows), `description_short`, `description`; combinations: `combination_attributes`
  (`{"<id_attribute_group>": id_attribute}`, one new combination per call), `combination_price` (may be negative),
  `combination_quantity`, `combination_qty` (`{"<id_product_attribute>": quantity}`), `combination_delete` (ids);
  images: `images[]` (JPEG, PNG, GIF, WebP; size limit set by the shop), `image_delete` (image ids).
- `status` of a product: `approved`, `pending` (waits for the shop when "Check new products" is on), `rejected`.
  `live` says whether it is shown and sold now (shop open, approved, `active`).
- Cart answers (section 4) give each line of a seller's product `seller: {id, name, url}` and a "Sold by" entry in
  `customizations`.
- Money: the platform takes the commission (seller's own rate, else the category's, else the default) on the line
  without tax after its share of the discounts; the seller earns the line with tax, less that share and the commission,
  plus their share of shipping. Credit slips reduce the earning. No money is transferred automatically: the shop
  records payouts.

### Exchange (BS Exchange, part of BS Marketplace)

Sellers swap products with each other; when the prices differ, one side pays the difference through the store. Present
while the marketplace is on; new offers also need **Marketplace → Exchange settings → Exchanges between sellers**.
Same authentication and errors as the seller routes above: reads need a seller, changes the REST nonce or a token and
an open shop. **An exchange of other sellers answers `404 bs_store_mp_not_found`, exactly like a missing one.** A
refused step is `400 bs_store_mp_invalid` with `data.fields` (`form`, `amount`, `id_address`, `tracking`, …).

| Route | Body | Answer |
| --- | --- | --- |
| `GET /seller/exchanges` | – | `{incoming, outgoing, active, history}`, each a list of exchanges (short form) |
| `POST /seller/exchanges` | `{id_product, id_product_attribute?, my_product, my_product_attribute?, payer, amount, message?}` | 201 + the exchange |
| `GET /seller/exchanges/{id}` | – | the exchange (below) |
| `POST /seller/exchanges/{id}/accept` · `/reject` · `/withdraw` | `{message?}` | the exchange |
| `POST /seller/exchanges/{id}/counter` | `{payer, amount, message?}` | the exchange |
| `PUT /seller/exchanges/{id}/address` | `{id_address}` (one of the caller's addresses) | the exchange |
| `GET /seller/exchanges/{id}/checkout` | – | the exchange + `addresses [{id, lines}]`, `methods [{id, title, description}]` (only for the payer while payment is due), `shipping_rule` |
| `POST /seller/exchanges/{id}/checkout` | `{payment_method, id_address?}` | like `POST /checkout/order`: `{ok, errors, status: placed \| redirect \| pending \| error, order?, instructions?, url?}` (422 on error) |
| `POST /seller/exchanges/{id}/ship` | `{tracking?}` | the exchange |
| `POST /seller/exchanges/{id}/receive` | – | the exchange |

- `id_product` is the other seller's product (it must be **open to exchange**: product field `exchange_open: 1`,
  also in `GET /seller/products/{id}`); `my_product` one of the caller's products for sale. Combinations: the
  `id_product_attribute` of each (0 for a product without combinations). One piece of each is exchanged.
- `payer` is read from the caller's side: `me`, `them` or `none`; `amount` ≥ 0 with at most two decimals, in the shop
  currency. Amount 0 or `none` means an even swap. One open exchange per pair of product lines.
- The exchange: `{id, state, state_label, side (a = offered, b = asked), list, mine, theirs ({id, id_product_attribute,
  name, variant, url, image, price, price_formatted}), other_shop, other_url, payer (me | them | none), amount,
  amount_formatted, offer (text), expires, updated, url, actions [accept, reject, counter, withdraw, address, pay, ship,
  receive], needs_payment, paid, id_order (the payer's payment order), fee (commission, for the payee), you_receive,
  my_address, my_address_id, their_address (once agreed), their_address_set, my_shipped, my_tracking, their_shipped,
  their_tracking, my_received, their_received, history [{date, who, step, offer, message}]}`.
- States: `proposed` → `countered` (any number of counter-offers, each answered by the other side) → `accepted` (both
  products are taken off sale: stock −1 each) → `agreed` (both delivery addresses given and the difference paid) →
  `completed` (both confirmed receipt); or `rejected`, `withdrawn` (either side, before acceptance), `expired`
  (unanswered, or accepted but not settled, after the shop's number of days; an order waiting for a bank wire stops
  the clock) or `cancelled` (by the shop). Expired and cancelled exchanges put the products back on sale.
- Payment: a store order with one "Exchange surcharge" line priced for that cart only, paid with the store's methods
  except cash on delivery and payment in the shop (no delivery, nobody comes to the shop). The order's paid status
  makes the exchange paid; a cancelled or refunded order cancels it; a payment error lets the payer start again.
- Money: the payee is credited the difference less the exchange commission (Exchange settings, else the default
  commission) when the exchange is completed; it appears as a seller order part of the payment order in
  `GET /seller/orders` and in the balance of `GET /seller/payouts`. Shipping is arranged by the sellers themselves.

## 11. Notifications and abandoned carts

Notification routes are part of BS Store; `recovery/contact` is present only while the BS Abandoned Carts plugin and
its switch are on. Same rules as the cart routes: a browser sends the REST nonce (`X-WP-Nonce`); an app with the headless
API on sends its bearer token (and `X-BS-Cart` for the cart). All are `POST` with a JSON body.

| Route | Body | Who |
| --- | --- | --- |
| `POST /push/token` | `{token, platform}` — FCM registration token of the app; `platform` android, ios or web | signed-in customer (Bearer); 401 / 403 otherwise |
| `POST /push/subscribe` | the browser's `PushSubscription.toJSON()`: `{endpoint, keys: {p256dh, auth}}` | anyone with a cart; tied to the cart and the signed-in customer |
| `POST /push/unsubscribe` | `{endpoint}` (or the FCM token) | anyone |
| `POST /notify/consent` | `{kind: "sms", phone, id_country, granted}` or `{kind: "email", email, granted}` | anyone; the number becomes E.164 with the country's calling code |
| `POST /recovery/contact` | `{email, consent}` | anyone with a cart; with the theme's GDPR mode on, `consent: true` is required (else `{"ok": false, "reason": "consent"}`) |

```json
POST /push/token   {"token": "fGx…:APA91b…", "platform": "android"}   →  {"ok": true}
POST /notify/consent {"kind": "sms", "phone": "064 123 4567", "id_country": 190, "granted": true}
                   →  {"ok": true, "contact": "+3816*****567"}
```

- Push consent is the subscription itself (the browser asked for permission after a click; an app asked the OS).
  SMS is sent only to numbers with `granted: true`. Email reminders go to registered customers, and to guests who gave
  their address (GDPR mode: after ticking the box); every email carries an unsubscribe link and List-Unsubscribe headers.
- Reminder links have the form `/?bs_store_recover=<signed token>` (open them in a browser or a web view: they restore
  the cart and redirect to the cart or the checkout step; they never sign anyone in). Unsubscribe links:
  `/?bs_store_unsubscribe=<signed token>`.
- The Web Push service worker is served from `/?bs_store_push_sw=1` (scope `/`); the VAPID public key is in the
  `bs-store-notify` script data on store pages.
