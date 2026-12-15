-- Credit slips: money given back for returned or refunded lines and shipping.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_order_slip (
  id_order_slip int(10) unsigned NOT NULL AUTO_INCREMENT,
  conversion_rate decimal(20,6) NOT NULL DEFAULT 1.000000,
  id_customer int(10) unsigned NOT NULL DEFAULT 0,
  id_order int(10) unsigned NOT NULL DEFAULT 0,
  total_products_tax_excl decimal(20,6) NOT NULL DEFAULT 0.000000,
  total_products_tax_incl decimal(20,6) NOT NULL DEFAULT 0.000000,
  total_shipping_tax_excl decimal(20,6) NOT NULL DEFAULT 0.000000,
  total_shipping_tax_incl decimal(20,6) NOT NULL DEFAULT 0.000000,
  shipping_cost tinyint(3) unsigned NOT NULL DEFAULT 0,
  amount decimal(20,6) NOT NULL DEFAULT 0.000000,
  shipping_cost_amount decimal(20,6) NOT NULL DEFAULT 0.000000,
  partial tinyint(1) NOT NULL DEFAULT 0,
  order_slip_type int(11) NOT NULL DEFAULT 0,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_upd datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_order_slip),
  KEY id_customer (id_customer),
  KEY id_order (id_order)
) {charset_collate};
