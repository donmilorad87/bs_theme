-- Link: cart ↔ cart rule (vouchers in a cart; Service\CartRuleService).
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_cart_cart_rule (
  id_cart int(10) unsigned NOT NULL,
  id_cart_rule int(10) unsigned NOT NULL,
  PRIMARY KEY  (id_cart,id_cart_rule),
  KEY id_cart_rule (id_cart_rule)
) {charset_collate};
