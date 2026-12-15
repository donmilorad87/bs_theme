-- A named set of tax rules; products and carriers point at one.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_tax_rules_group (
  id_tax_rules_group int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(50) NOT NULL,
  active tinyint(1) NOT NULL DEFAULT 1,
  deleted tinyint(1) NOT NULL DEFAULT 0,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_upd datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_tax_rules_group)
) {charset_collate};
