-- Table of the Stock model.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_stock (
  id_stock int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_warehouse int(10) unsigned NOT NULL DEFAULT 0,
  id_product int(10) unsigned NOT NULL DEFAULT 0,
  id_product_attribute int(10) unsigned NOT NULL DEFAULT 0,
  reference varchar(32) NOT NULL DEFAULT '',
  ean13 varchar(13) NOT NULL DEFAULT '',
  upc varchar(12) NOT NULL DEFAULT '',
  physical_quantity int(11) NOT NULL DEFAULT 0,
  usable_quantity int(11) NOT NULL DEFAULT 0,
  price_te decimal(20,6) NOT NULL DEFAULT 0.000000,
  PRIMARY KEY  (id_stock),
  KEY id_warehouse (id_warehouse),
  KEY id_product (id_product),
  KEY id_product_attribute (id_product_attribute)
) {charset_collate};
