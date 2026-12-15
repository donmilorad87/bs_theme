-- Shops a warehouse serves.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_warehouse_shop (
  id_warehouse int(10) unsigned NOT NULL,
  id_shop int(10) unsigned NOT NULL,
  PRIMARY KEY  (id_warehouse,id_shop),
  KEY id_shop (id_shop)
) {charset_collate};
