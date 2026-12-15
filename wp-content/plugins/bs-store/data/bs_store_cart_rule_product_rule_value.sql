-- Values of a product rule: product, category, attribute, brand or supplier ids.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_cart_rule_product_rule_value (
  id_product_rule int(10) unsigned NOT NULL,
  id_item int(10) unsigned NOT NULL,
  PRIMARY KEY  (id_product_rule,id_item),
  KEY id_item (id_item)
) {charset_collate};
