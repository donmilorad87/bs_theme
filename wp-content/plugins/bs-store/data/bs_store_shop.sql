-- Multistore: one shop.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_shop (
  id_shop int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_shop_group int(10) unsigned NOT NULL,
  name varchar(64) NOT NULL,
  id_category int(10) unsigned NOT NULL DEFAULT 1,
  active tinyint(1) NOT NULL DEFAULT 1,
  deleted tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id_shop),
  KEY id_shop_group (id_shop_group,deleted)
) {charset_collate};
