-- Which tax applies for a country / state / postcode range inside a tax rules group.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_tax_rule (
  id_tax_rule int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_tax_rules_group int(10) unsigned NOT NULL,
  id_country int(10) unsigned NOT NULL,
  id_state int(10) unsigned NOT NULL DEFAULT 0,
  zipcode_from varchar(12) NOT NULL DEFAULT '',
  zipcode_to varchar(12) NOT NULL DEFAULT '',
  id_tax int(10) unsigned NOT NULL,
  behavior tinyint(1) NOT NULL DEFAULT 0,
  description varchar(100) NOT NULL DEFAULT '',
  PRIMARY KEY  (id_tax_rule),
  KEY id_tax_rules_group (id_tax_rules_group,id_country,id_state,zipcode_from),
  KEY id_tax (id_tax)
) {charset_collate};
