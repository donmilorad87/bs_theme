-- Link: combination ↔ the product images that show it.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_product_attribute_image (
  id_product_attribute int(10) unsigned NOT NULL,
  id_image int(10) unsigned NOT NULL,
  PRIMARY KEY  (id_product_attribute,id_image),
  KEY id_image (id_image)
) {charset_collate};
