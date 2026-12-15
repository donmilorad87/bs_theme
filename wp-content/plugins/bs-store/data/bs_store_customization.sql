-- Table of the Customization model: what a customer typed or uploaded for a customizable product in a cart.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_customization (
  id_customization int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_product_attribute int(10) unsigned NOT NULL DEFAULT 0,
  id_address_delivery int(10) unsigned NOT NULL DEFAULT 0,
  id_cart int(10) unsigned NOT NULL DEFAULT 0,
  id_product int(10) NOT NULL DEFAULT 0,
  quantity int(10) NOT NULL DEFAULT 0,
  quantity_refunded int(11) NOT NULL DEFAULT 0,
  quantity_returned int(11) NOT NULL DEFAULT 0,
  in_cart tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id_customization),
  KEY id_product_attribute (id_product_attribute),
  KEY id_address_delivery (id_address_delivery),
  KEY id_cart_product (id_cart,id_product,id_product_attribute),
  KEY id_product (id_product)
) {charset_collate};
