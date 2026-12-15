-- Link: product ↔ the carriers allowed to ship it (by the carrier's id_reference).
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_product_carrier (
  id_product int(10) unsigned NOT NULL,
  id_carrier_reference int(10) unsigned NOT NULL,
  PRIMARY KEY  (id_product,id_carrier_reference)
) {charset_collate};
