-- Vouchers (cart rules) used on an order, with the amount they took off.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_order_cart_rule (
  id_order_cart_rule int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_order int(10) unsigned NOT NULL DEFAULT 0,
  id_cart_rule int(10) unsigned NOT NULL DEFAULT 0,
  id_order_invoice int(10) unsigned NOT NULL DEFAULT 0,
  name varchar(254) NOT NULL DEFAULT '',
  value decimal(20,6) NOT NULL DEFAULT 0.000000,
  value_tax_excl decimal(20,6) NOT NULL DEFAULT 0.000000,
  free_shipping tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id_order_cart_rule),
  KEY id_order (id_order),
  KEY id_cart_rule (id_cart_rule),
  KEY id_order_invoice (id_order_invoice)
) {charset_collate};
