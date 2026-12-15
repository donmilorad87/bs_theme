-- Link: product ↔ its accessories (other products).
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_accessory (
  id_product_1 int(10) unsigned NOT NULL,
  id_product_2 int(10) unsigned NOT NULL,
  PRIMARY KEY  (id_product_1,id_product_2),
  KEY id_product_2 (id_product_2)
) {charset_collate};
