-- Table of the StockAvailable model.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_stock_available (
  id_stock_available int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_product int(10) unsigned NOT NULL DEFAULT 0,
  id_product_attribute int(10) unsigned NOT NULL DEFAULT 0,
  id_shop int(10) unsigned NOT NULL DEFAULT 0,
  id_shop_group int(10) unsigned NOT NULL DEFAULT 0,
  quantity int(11) NOT NULL DEFAULT 0,
  depends_on_stock tinyint(1) NOT NULL DEFAULT 0,
  out_of_stock int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id_stock_available),
  UNIQUE KEY product_sqlstock (id_product,id_product_attribute,id_shop,id_shop_group),
  KEY id_product (id_product),
  KEY id_product_attribute (id_product_attribute),
  KEY id_shop (id_shop),
  KEY id_shop_group (id_shop_group)
) {charset_collate};
