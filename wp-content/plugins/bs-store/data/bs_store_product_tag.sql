-- Tags of a product.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_product_tag (
  id_product int(10) unsigned NOT NULL,
  id_tag int(10) unsigned NOT NULL,
  PRIMARY KEY  (id_product,id_tag),
  KEY id_tag (id_tag)
) {charset_collate};
