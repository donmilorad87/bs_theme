-- Table of the WarehouseProductLocation model.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_warehouse_product_location (
  id_warehouse_product_location int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_product int(10) unsigned NOT NULL DEFAULT 0,
  id_product_attribute int(10) unsigned NOT NULL DEFAULT 0,
  id_warehouse int(10) unsigned NOT NULL DEFAULT 0,
  location varchar(64) NOT NULL DEFAULT '',
  PRIMARY KEY  (id_warehouse_product_location),
  UNIQUE KEY id_product (id_product,id_product_attribute,id_warehouse),
  KEY id_product_attribute (id_product_attribute),
  KEY id_warehouse (id_warehouse)
) {charset_collate};
