-- One condition of a catalog price rule: type is category, manufacturer, supplier, attribute or feature; value is the id.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_specific_price_rule_condition (
  id_specific_price_rule_condition int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_specific_price_rule_condition_group int(10) unsigned NOT NULL,
  type varchar(255) NOT NULL DEFAULT '',
  value varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY  (id_specific_price_rule_condition),
  KEY id_specific_price_rule_condition_group (id_specific_price_rule_condition_group)
) {charset_collate};
