-- Table of the Warehouse model.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_warehouse (
  id_warehouse int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_currency int(10) unsigned NOT NULL DEFAULT 0,
  id_address int(10) unsigned NOT NULL DEFAULT 0,
  id_employee int(10) unsigned NOT NULL DEFAULT 0,
  reference varchar(32) NOT NULL DEFAULT '',
  name varchar(45) NOT NULL DEFAULT '',
  management_type varchar(255) NOT NULL DEFAULT 'WA',
  deleted tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id_warehouse),
  KEY id_currency (id_currency),
  KEY id_address (id_address),
  KEY id_employee (id_employee)
) {charset_collate};
