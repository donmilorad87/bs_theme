-- Products inside a pack product, with quantity.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_pack (
  id_product_pack int(10) unsigned NOT NULL,
  id_product_item int(10) unsigned NOT NULL,
  id_product_attribute_item int(10) unsigned NOT NULL DEFAULT 0,
  quantity int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY  (id_product_pack,id_product_item,id_product_attribute_item),
  KEY id_product_item (id_product_item)
) {charset_collate};
