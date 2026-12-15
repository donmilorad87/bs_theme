-- An exchange of two sellers' products (Exchange\Exchange). Side A proposed: A's product (id_product_a) for B's.
-- payer: a | b | none, amount: the difference the payer pays (shop currency). last_by: side who made the current offer.
-- state: see Exchange\ExchangeRules. reserved: 1 while both products are held (stock taken 1 each).
-- id_address_a / _b: store address where A / B wants to receive the other's item. id_cart / id_order: the store cart
-- and order of the payment. rate, commission, earning: fixed when accepted (earning = what the payee is credited).
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_mp_exchange (
  id_exchange int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_seller_a int(10) unsigned NOT NULL,
  id_product_a int(10) unsigned NOT NULL,
  id_product_attribute_a int(10) unsigned NOT NULL DEFAULT 0,
  id_seller_b int(10) unsigned NOT NULL,
  id_product_b int(10) unsigned NOT NULL,
  id_product_attribute_b int(10) unsigned NOT NULL DEFAULT 0,
  payer varchar(8) NOT NULL DEFAULT 'none',
  amount decimal(20,6) NOT NULL DEFAULT 0.000000,
  id_currency int(10) unsigned NOT NULL DEFAULT 0,
  last_by char(1) NOT NULL DEFAULT 'a',
  state varchar(16) NOT NULL DEFAULT 'proposed',
  reserved tinyint(1) unsigned NOT NULL DEFAULT 0,
  id_address_a int(10) unsigned NOT NULL DEFAULT 0,
  id_address_b int(10) unsigned NOT NULL DEFAULT 0,
  id_cart int(10) unsigned NOT NULL DEFAULT 0,
  id_order int(10) unsigned NOT NULL DEFAULT 0,
  rate decimal(7,3) NOT NULL DEFAULT 0.000,
  commission decimal(20,6) NOT NULL DEFAULT 0.000000,
  earning decimal(20,6) NOT NULL DEFAULT 0.000000,
  tracking_a varchar(64) NOT NULL DEFAULT '',
  tracking_b varchar(64) NOT NULL DEFAULT '',
  date_shipped_a datetime DEFAULT NULL,
  date_shipped_b datetime DEFAULT NULL,
  date_received_a datetime DEFAULT NULL,
  date_received_b datetime DEFAULT NULL,
  date_paid datetime DEFAULT NULL,
  date_expires datetime DEFAULT NULL,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_upd datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_exchange),
  KEY id_seller_a (id_seller_a),
  KEY id_seller_b (id_seller_b),
  KEY state (state),
  KEY id_cart (id_cart)
) {charset_collate};
