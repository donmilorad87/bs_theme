-- One seller's part of a store order (Model\SellerOrder): the store order itself is never split.
-- Money: products and discounts tax excluded and included, the seller's share of shipping, the platform's commission
-- and what the platform owes the seller (earning, already reduced by refunds). status: new | shipped | delivered | cancelled.
-- date_settle: when the earning can be paid out (settle status reached + the waiting days); NULL until then.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_mp_order (
  id_mp_order int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_order int(10) unsigned NOT NULL,
  id_seller int(10) unsigned NOT NULL,
  id_currency int(10) unsigned NOT NULL DEFAULT 0,
  products_tax_excl decimal(20,6) NOT NULL DEFAULT 0.000000,
  products_tax_incl decimal(20,6) NOT NULL DEFAULT 0.000000,
  discount_tax_excl decimal(20,6) NOT NULL DEFAULT 0.000000,
  discount_tax_incl decimal(20,6) NOT NULL DEFAULT 0.000000,
  shipping_tax_incl decimal(20,6) NOT NULL DEFAULT 0.000000,
  commission decimal(20,6) NOT NULL DEFAULT 0.000000,
  earning decimal(20,6) NOT NULL DEFAULT 0.000000,
  refunded_tax_incl decimal(20,6) NOT NULL DEFAULT 0.000000,
  status varchar(16) NOT NULL DEFAULT 'new',
  tracking_number varchar(64) NOT NULL DEFAULT '',
  date_shipped datetime DEFAULT NULL,
  date_settle datetime DEFAULT NULL,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_upd datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_mp_order),
  UNIQUE KEY order_seller (id_order,id_seller),
  KEY id_seller (id_seller)
) {charset_collate};
