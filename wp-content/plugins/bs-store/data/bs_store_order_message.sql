-- Predefined messages the shop can send on an order.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_order_message (
  id_order_message int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(128) NOT NULL,
  message text NOT NULL,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_order_message)
) {charset_collate};
