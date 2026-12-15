-- Lines of a cart: one row per product / combination / delivery address (Model\CartProduct).
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_cart_product (
  id_cart int(10) unsigned NOT NULL,
  id_product int(10) unsigned NOT NULL,
  id_address_delivery int(10) unsigned NOT NULL DEFAULT 0,
  id_shop int(10) unsigned NOT NULL DEFAULT 1,
  id_product_attribute int(10) unsigned NOT NULL DEFAULT 0,
  quantity int(10) unsigned NOT NULL DEFAULT 0,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_cart,id_product,id_product_attribute,id_address_delivery),
  KEY id_product_attribute (id_product_attribute),
  KEY id_cart_order (id_cart,date_add,id_product,id_product_attribute)
) {charset_collate};
