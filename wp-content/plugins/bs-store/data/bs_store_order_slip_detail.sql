-- Lines of a credit slip.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_order_slip_detail (
  id_order_slip int(10) unsigned NOT NULL,
  id_order_detail int(10) unsigned NOT NULL,
  product_quantity int(10) unsigned NOT NULL DEFAULT 0,
  unit_price_tax_excl decimal(20,6) NOT NULL DEFAULT 0.000000,
  unit_price_tax_incl decimal(20,6) NOT NULL DEFAULT 0.000000,
  total_price_tax_excl decimal(20,6) NOT NULL DEFAULT 0.000000,
  total_price_tax_incl decimal(20,6) NOT NULL DEFAULT 0.000000,
  amount_tax_excl decimal(20,6) NOT NULL DEFAULT 0.000000,
  amount_tax_incl decimal(20,6) NOT NULL DEFAULT 0.000000,
  PRIMARY KEY  (id_order_slip,id_order_detail)
) {charset_collate};
