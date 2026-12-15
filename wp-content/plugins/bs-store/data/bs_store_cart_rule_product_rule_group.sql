-- Product selection groups of a cart rule: the cart needs at least quantity products matching every rule of the group.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_cart_rule_product_rule_group (
  id_product_rule_group int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_cart_rule int(10) unsigned NOT NULL,
  quantity int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY  (id_product_rule_group),
  KEY id_cart_rule (id_cart_rule)
) {charset_collate};
