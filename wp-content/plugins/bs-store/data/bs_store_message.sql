-- Message the customer left with the order at checkout (kept as in thirty bees).
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_message (
  id_message int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_cart int(10) unsigned NOT NULL DEFAULT 0,
  id_customer int(10) unsigned NOT NULL DEFAULT 0,
  id_employee bigint(20) unsigned NOT NULL DEFAULT 0,
  id_order int(10) unsigned NOT NULL DEFAULT 0,
  message varchar(255) NOT NULL DEFAULT '',
  private tinyint(1) NOT NULL DEFAULT 1,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_message),
  KEY id_cart (id_cart),
  KEY id_customer (id_customer),
  KEY id_employee (id_employee),
  KEY id_order (id_order)
) {charset_collate};
