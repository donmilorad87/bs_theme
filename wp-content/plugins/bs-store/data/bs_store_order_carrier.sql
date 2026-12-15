-- Carrier of an order with its weight, shipping cost and tracking number.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_order_carrier (
  id_order_carrier int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_order int(10) unsigned NOT NULL DEFAULT 0,
  id_carrier int(10) unsigned NOT NULL DEFAULT 0,
  id_order_invoice int(10) unsigned NOT NULL DEFAULT 0,
  weight decimal(20,6) NOT NULL DEFAULT 0.000000,
  shipping_cost_tax_excl decimal(20,6) NOT NULL DEFAULT 0.000000,
  shipping_cost_tax_incl decimal(20,6) NOT NULL DEFAULT 0.000000,
  tracking_number varchar(64) NOT NULL DEFAULT '',
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_order_carrier),
  KEY id_order (id_order),
  KEY id_carrier (id_carrier),
  KEY id_order_invoice (id_order_invoice)
) {charset_collate};
