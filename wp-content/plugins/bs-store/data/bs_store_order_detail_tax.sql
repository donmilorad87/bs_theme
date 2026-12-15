-- Tax amounts of an order line, per tax.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_order_detail_tax (
  id_order_detail int(10) unsigned NOT NULL,
  id_tax int(10) unsigned NOT NULL,
  unit_amount decimal(20,6) NOT NULL DEFAULT 0.000000,
  total_amount decimal(20,6) NOT NULL DEFAULT 0.000000,
  PRIMARY KEY  (id_order_detail,id_tax),
  KEY id_tax (id_tax)
) {charset_collate};
