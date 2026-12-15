-- Order statuses. unremovable = the store relies on it (BS_OS_* settings); deleted = soft-deleted, old orders still show it.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_order_state (
  id_order_state int(10) unsigned NOT NULL AUTO_INCREMENT,
  invoice tinyint(1) unsigned NOT NULL DEFAULT 0,
  send_email tinyint(1) unsigned NOT NULL DEFAULT 0,
  module_name varchar(64) NOT NULL DEFAULT '',
  color varchar(32) NOT NULL DEFAULT '',
  unremovable tinyint(1) unsigned NOT NULL DEFAULT 0,
  hidden tinyint(1) unsigned NOT NULL DEFAULT 0,
  logable tinyint(1) NOT NULL DEFAULT 0,
  delivery tinyint(1) unsigned NOT NULL DEFAULT 0,
  shipped tinyint(1) unsigned NOT NULL DEFAULT 0,
  paid tinyint(1) unsigned NOT NULL DEFAULT 0,
  pdf_invoice tinyint(1) unsigned NOT NULL DEFAULT 0,
  pdf_delivery tinyint(1) unsigned NOT NULL DEFAULT 0,
  deleted tinyint(1) unsigned NOT NULL DEFAULT 0,
  active tinyint(1) unsigned NOT NULL DEFAULT 1,
  name varchar(64) NOT NULL,
  template varchar(64) NOT NULL DEFAULT '',
  email_subject varchar(128) NOT NULL DEFAULT '',
  PRIMARY KEY  (id_order_state),
  KEY module_name (module_name)
) {charset_collate};
