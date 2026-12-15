-- Merchandise return statuses.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_order_return_state (
  id_order_return_state int(10) unsigned NOT NULL AUTO_INCREMENT,
  color varchar(32) NOT NULL DEFAULT '',
  active tinyint(1) unsigned NOT NULL DEFAULT 1,
  name varchar(64) NOT NULL,
  PRIMARY KEY  (id_order_return_state)
) {charset_collate};
