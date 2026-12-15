-- Downloadable files of a product.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_product_attachment (
  id_product int(10) unsigned NOT NULL,
  id_attachment int(10) unsigned NOT NULL,
  PRIMARY KEY  (id_product,id_attachment),
  KEY id_attachment (id_attachment)
) {charset_collate};
