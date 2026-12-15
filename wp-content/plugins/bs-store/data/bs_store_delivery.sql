-- Shipping price of a carrier for one range and one zone. id_shop / id_shop_group 0 = every shop.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_delivery (
  id_delivery int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_shop int(10) unsigned NOT NULL DEFAULT 0,
  id_shop_group int(10) unsigned NOT NULL DEFAULT 0,
  id_carrier int(10) unsigned NOT NULL,
  id_range_price int(10) unsigned NOT NULL DEFAULT 0,
  id_range_weight int(10) unsigned NOT NULL DEFAULT 0,
  id_zone int(10) unsigned NOT NULL,
  price decimal(20,6) NOT NULL,
  PRIMARY KEY  (id_delivery),
  KEY id_carrier (id_carrier,id_zone),
  KEY id_range_price (id_range_price),
  KEY id_range_weight (id_range_weight)
) {charset_collate};
