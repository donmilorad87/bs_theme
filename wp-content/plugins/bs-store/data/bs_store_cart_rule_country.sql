-- Link: cart rule ↔ countries of delivery it is limited to.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_cart_rule_country (
  id_cart_rule int(10) unsigned NOT NULL,
  id_country int(10) unsigned NOT NULL,
  PRIMARY KEY  (id_cart_rule,id_country),
  KEY id_country (id_country)
) {charset_collate};
