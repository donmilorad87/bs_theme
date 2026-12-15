-- Shipping and tax zones.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_zone (
  id_zone int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(64) NOT NULL,
  active tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id_zone)
) {charset_collate};
