-- Order in which specific-price conditions are tried for a product (id_product 0 = store default).
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_specific_price_priority (
  id_specific_price_priority int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_product int(10) unsigned NOT NULL,
  priority varchar(80) NOT NULL DEFAULT '',
  PRIMARY KEY  (id_specific_price_priority),
  UNIQUE KEY id_product (id_product)
) {charset_collate};
