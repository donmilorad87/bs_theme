-- Rules of a product selection group: which kind of item its values are.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_cart_rule_product_rule (
  id_product_rule int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_product_rule_group int(10) unsigned NOT NULL,
  type varchar(16) NOT NULL DEFAULT '',
  PRIMARY KEY  (id_product_rule),
  KEY id_product_rule_group (id_product_rule_group)
) {charset_collate};
