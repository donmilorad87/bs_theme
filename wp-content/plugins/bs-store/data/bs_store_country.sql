-- Countries. The name is stored in English and translated at output by the theme.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_country (
  id_country int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_zone int(10) unsigned NOT NULL,
  id_currency int(10) unsigned NOT NULL DEFAULT 0,
  iso_code varchar(3) NOT NULL,
  name varchar(64) NOT NULL,
  call_prefix int(10) NOT NULL DEFAULT 0,
  active tinyint(1) NOT NULL DEFAULT 0,
  contains_states tinyint(1) NOT NULL DEFAULT 0,
  need_identification_number tinyint(1) NOT NULL DEFAULT 0,
  need_zip_code tinyint(1) NOT NULL DEFAULT 1,
  zip_code_format varchar(12) NOT NULL DEFAULT '',
  display_tax_label tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY  (id_country),
  UNIQUE KEY iso_code (iso_code),
  KEY id_zone (id_zone)
) {charset_collate};
