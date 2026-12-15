-- Store log: errors and notable events, newest first on Advanced Parameters → Logs. id_employee is the WordPress user id (0 = no user).
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_log (
  id_log int(10) unsigned NOT NULL AUTO_INCREMENT,
  severity tinyint(1) NOT NULL DEFAULT 1,
  error_code int(11) NOT NULL DEFAULT 0,
  message text NOT NULL,
  object_type varchar(32) NOT NULL DEFAULT '',
  object_id int(10) unsigned NOT NULL DEFAULT 0,
  id_employee int(10) unsigned NOT NULL DEFAULT 0,
  date_add datetime NOT NULL,
  date_upd datetime NOT NULL,
  PRIMARY KEY  (id_log),
  KEY severity (severity)
) {charset_collate};
