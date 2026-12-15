-- Store settings. id_shop / id_shop_group 0 = applies to every shop; a shop value wins over its group, a group over the global one.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_configuration (
  id_configuration int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_shop_group int(10) unsigned NOT NULL DEFAULT 0,
  id_shop int(10) unsigned NOT NULL DEFAULT 0,
  name varchar(190) NOT NULL,
  value text,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_upd datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_configuration),
  UNIQUE KEY scope (name,id_shop_group,id_shop)
) {charset_collate};
