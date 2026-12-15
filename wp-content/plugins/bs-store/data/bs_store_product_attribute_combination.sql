-- Link: combination ↔ the attribute values it is made of.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_product_attribute_combination (
  id_attribute int(10) unsigned NOT NULL,
  id_product_attribute int(10) unsigned NOT NULL,
  PRIMARY KEY  (id_attribute,id_product_attribute),
  KEY id_product_attribute (id_product_attribute)
) {charset_collate};
