-- Table of the ProductSupplier model.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_product_supplier (
  id_product_supplier int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_product int(10) unsigned NOT NULL DEFAULT 0,
  id_product_attribute int(10) unsigned NOT NULL DEFAULT 0,
  id_supplier int(10) unsigned NOT NULL DEFAULT 0,
  product_supplier_name varchar(128) NOT NULL DEFAULT '',
  product_supplier_reference varchar(32) NOT NULL DEFAULT '',
  product_supplier_price_te decimal(20,6) NOT NULL DEFAULT 0.000000,
  product_supplier_comment varchar(250) NOT NULL DEFAULT '',
  id_currency int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id_product_supplier),
  KEY id_product (id_product),
  KEY id_product_attribute (id_product_attribute),
  KEY id_supplier (id_supplier),
  KEY id_currency (id_currency)
) {charset_collate};
