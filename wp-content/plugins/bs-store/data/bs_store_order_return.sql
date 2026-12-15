-- Merchandise return requests. state: id_order_return_state.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_order_return (
  id_order_return int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_customer int(10) unsigned NOT NULL DEFAULT 0,
  id_order int(10) unsigned NOT NULL DEFAULT 0,
  state tinyint(1) unsigned NOT NULL DEFAULT 1,
  question text,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_upd datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_order_return),
  KEY id_customer (id_customer),
  KEY id_order (id_order)
) {charset_collate};
