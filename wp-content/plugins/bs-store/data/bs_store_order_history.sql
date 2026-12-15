-- Status changes of an order. id_employee: WordPress user who changed it, 0 for the store itself.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_order_history (
  id_order_history int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_employee bigint(20) unsigned NOT NULL DEFAULT 0,
  id_order int(10) unsigned NOT NULL DEFAULT 0,
  id_order_state int(10) unsigned NOT NULL DEFAULT 0,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_order_history),
  KEY id_employee (id_employee),
  KEY id_order (id_order),
  KEY id_order_state (id_order_state)
) {charset_collate};
