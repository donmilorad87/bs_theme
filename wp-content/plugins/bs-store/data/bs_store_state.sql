-- States / provinces of a country.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_state (
  id_state int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_country int(10) unsigned NOT NULL,
  id_zone int(10) unsigned NOT NULL,
  name varchar(64) NOT NULL,
  iso_code varchar(7) NOT NULL,
  tax_behavior smallint(1) NOT NULL DEFAULT 0,
  active tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id_state),
  KEY id_country (id_country),
  KEY id_zone (id_zone),
  KEY name (name)
) {charset_collate};
