-- Link: pairs of cart rules that may be combined (used when both limit their combinations).
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_cart_rule_combination (
  id_cart_rule_1 int(10) unsigned NOT NULL,
  id_cart_rule_2 int(10) unsigned NOT NULL,
  PRIMARY KEY  (id_cart_rule_1,id_cart_rule_2),
  KEY id_cart_rule_2 (id_cart_rule_2)
) {charset_collate};
