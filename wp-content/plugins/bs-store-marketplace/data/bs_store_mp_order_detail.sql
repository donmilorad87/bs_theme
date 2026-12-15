-- Commission per order line of a seller (Model\SellerOrderLine), one row per store order line (id_order_detail).
-- rate: commission percentage used. commission and earning are already reduced by refunds (refunded_tax_incl).
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_mp_order_detail (
  id_mp_order_detail int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_order_detail int(10) unsigned NOT NULL,
  id_mp_order int(10) unsigned NOT NULL,
  id_seller int(10) unsigned NOT NULL,
  amount_tax_excl decimal(20,6) NOT NULL DEFAULT 0.000000,
  amount_tax_incl decimal(20,6) NOT NULL DEFAULT 0.000000,
  discount_tax_excl decimal(20,6) NOT NULL DEFAULT 0.000000,
  discount_tax_incl decimal(20,6) NOT NULL DEFAULT 0.000000,
  rate decimal(7,3) NOT NULL DEFAULT 0.000,
  commission decimal(20,6) NOT NULL DEFAULT 0.000000,
  earning decimal(20,6) NOT NULL DEFAULT 0.000000,
  refunded_tax_incl decimal(20,6) NOT NULL DEFAULT 0.000000,
  PRIMARY KEY  (id_mp_order_detail),
  UNIQUE KEY id_order_detail (id_order_detail),
  KEY id_mp_order (id_mp_order)
) {charset_collate};
