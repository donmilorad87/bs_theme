-- A group of conditions of a catalog price rule; a product must satisfy all conditions of one group.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_specific_price_rule_condition_group (
  id_specific_price_rule_condition_group int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_specific_price_rule int(10) unsigned NOT NULL,
  PRIMARY KEY  (id_specific_price_rule_condition_group),
  KEY id_specific_price_rule (id_specific_price_rule)
) {charset_collate};
