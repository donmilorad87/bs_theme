-- Link: cart rule ↔ customer groups it is limited to.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_cart_rule_group (
  id_cart_rule int(10) unsigned NOT NULL,
  id_group int(10) unsigned NOT NULL,
  PRIMARY KEY  (id_cart_rule,id_group),
  KEY id_group (id_group)
) {charset_collate};
