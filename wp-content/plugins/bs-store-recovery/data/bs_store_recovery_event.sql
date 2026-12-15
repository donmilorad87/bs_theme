-- Timeline of a followed cart: tracked, contact, step, abandoned, reminder, reminder_failed, clicked, returned,
-- recovered, converted, lost. Times are UTC. {prefix} and {charset_collate} are filled in by Database\Migrator.
-- dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_recovery_event (
  id_recovery_event int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_recovery_cart int(10) unsigned NOT NULL DEFAULT 0,
  type varchar(24) NOT NULL DEFAULT '',
  position tinyint(3) unsigned NOT NULL DEFAULT 0,
  channel varchar(32) NOT NULL DEFAULT '',
  detail varchar(255) NOT NULL DEFAULT '',
  id_cart_rule int(10) unsigned NOT NULL DEFAULT 0,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_recovery_event),
  KEY id_recovery_cart (id_recovery_cart,id_recovery_event),
  KEY type (type,date_add)
) {charset_collate};
