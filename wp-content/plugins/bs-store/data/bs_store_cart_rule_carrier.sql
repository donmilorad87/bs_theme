-- Link: cart rule ↔ carriers it is limited to (id_carrier holds the carrier id_reference, as in thirty bees).
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_cart_rule_carrier (
  id_cart_rule int(10) unsigned NOT NULL,
  id_carrier int(10) unsigned NOT NULL,
  PRIMARY KEY  (id_cart_rule,id_carrier),
  KEY id_carrier (id_carrier)
) {charset_collate};
