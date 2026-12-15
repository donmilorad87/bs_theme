-- Table of the SpecificPriceRule model.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_specific_price_rule (
  id_specific_price_rule int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(255) NOT NULL DEFAULT '',
  id_shop int(10) unsigned NOT NULL DEFAULT 1,
  id_currency int(10) unsigned NOT NULL DEFAULT 0,
  id_country int(10) unsigned NOT NULL DEFAULT 0,
  id_group int(10) unsigned NOT NULL DEFAULT 0,
  from_quantity mediumint(8) unsigned NOT NULL DEFAULT 0,
  price decimal(20,6) NOT NULL DEFAULT 0.000000,
  reduction decimal(20,6) NOT NULL DEFAULT 0.000000,
  reduction_tax tinyint(1) NOT NULL DEFAULT 1,
  reduction_type varchar(255) NOT NULL DEFAULT '',
  `from` datetime DEFAULT NULL,
  `to` datetime DEFAULT NULL,
  PRIMARY KEY  (id_specific_price_rule),
  KEY id_shop (id_shop),
  KEY id_currency (id_currency),
  KEY id_country (id_country),
  KEY id_group (id_group)
) {charset_collate};
