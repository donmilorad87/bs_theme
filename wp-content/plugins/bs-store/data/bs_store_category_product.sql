-- Link: product ↔ category, with the product's position inside the category.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_category_product (
  id_category int(10) unsigned NOT NULL,
  id_product int(10) unsigned NOT NULL,
  position int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id_category,id_product),
  KEY id_product (id_product)
) {charset_collate};
