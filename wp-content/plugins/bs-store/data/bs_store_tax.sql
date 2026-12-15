-- Tax rates.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_tax (
  id_tax int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(32) NOT NULL,
  rate decimal(10,3) NOT NULL,
  active tinyint(1) NOT NULL DEFAULT 1,
  deleted tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id_tax)
) {charset_collate};
