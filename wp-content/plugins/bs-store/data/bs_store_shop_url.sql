-- Multistore: the addresses a shop answers on.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_shop_url (
  id_shop_url int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_shop int(10) unsigned NOT NULL,
  domain varchar(150) NOT NULL,
  domain_ssl varchar(150) NOT NULL DEFAULT '',
  physical_uri varchar(64) NOT NULL DEFAULT '',
  virtual_uri varchar(64) NOT NULL DEFAULT '',
  main tinyint(1) NOT NULL DEFAULT 0,
  active tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY  (id_shop_url),
  KEY id_shop (id_shop,main)
) {charset_collate};
