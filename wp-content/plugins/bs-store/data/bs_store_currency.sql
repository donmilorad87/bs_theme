-- Currencies. conversion_rate is relative to the default currency.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_currency (
  id_currency int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(32) NOT NULL,
  iso_code varchar(3) NOT NULL DEFAULT '0',
  iso_code_num varchar(3) NOT NULL DEFAULT '0',
  sign varchar(8) NOT NULL,
  blank tinyint(1) NOT NULL DEFAULT 0,
  format tinyint(1) unsigned NOT NULL DEFAULT 0,
  decimals tinyint(1) NOT NULL DEFAULT 1,
  decimal_places tinyint(1) unsigned NOT NULL DEFAULT 2,
  conversion_rate decimal(13,6) NOT NULL DEFAULT 1.000000,
  deleted tinyint(1) NOT NULL DEFAULT 0,
  active tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY  (id_currency)
) {charset_collate};
