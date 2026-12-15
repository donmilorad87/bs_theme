-- Table of the Combination model.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_product_attribute (
  id_product_attribute int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_product int(10) unsigned NOT NULL DEFAULT 0,
  reference varchar(32) NOT NULL DEFAULT '',
  supplier_reference varchar(32) NOT NULL DEFAULT '',
  location varchar(64) NOT NULL DEFAULT '',
  ean13 varchar(13) NOT NULL DEFAULT '',
  upc varchar(12) NOT NULL DEFAULT '',
  wholesale_price decimal(20,6) NOT NULL DEFAULT 0.000000,
  price decimal(20,6) NOT NULL DEFAULT 0.000000,
  ecotax decimal(20,6) NOT NULL DEFAULT 0.000000,
  quantity int(11) NOT NULL DEFAULT 0,
  weight decimal(20,6) NOT NULL DEFAULT 0.000000,
  width decimal(20,6) NOT NULL DEFAULT 0.000000,
  height decimal(20,6) NOT NULL DEFAULT 0.000000,
  depth decimal(20,6) NOT NULL DEFAULT 0.000000,
  unit_price_impact decimal(20,6) NOT NULL DEFAULT 0.000000,
  default_on tinyint(1) NOT NULL DEFAULT 0,
  minimal_quantity int(11) NOT NULL DEFAULT 1,
  available_date date DEFAULT NULL,
  PRIMARY KEY  (id_product_attribute),
  KEY id_product (id_product)
) {charset_collate};
