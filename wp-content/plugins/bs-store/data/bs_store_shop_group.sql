-- Multistore: a group of shops that can share customers, orders and stock.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_shop_group (
  id_shop_group int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(64) NOT NULL,
  share_customer tinyint(1) NOT NULL DEFAULT 0,
  share_order tinyint(1) NOT NULL DEFAULT 0,
  share_stock tinyint(1) NOT NULL DEFAULT 0,
  active tinyint(1) NOT NULL DEFAULT 1,
  deleted tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id_shop_group),
  KEY deleted (deleted,name)
) {charset_collate};
