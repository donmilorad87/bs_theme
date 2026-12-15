-- Table of the SupplyOrderHistory model.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_supply_order_history (
  id_supply_order_history int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_supply_order int(10) unsigned NOT NULL DEFAULT 0,
  id_employee int(10) unsigned NOT NULL DEFAULT 0,
  employee_lastname varchar(32) NOT NULL DEFAULT '',
  employee_firstname varchar(32) NOT NULL DEFAULT '',
  id_state int(10) unsigned NOT NULL DEFAULT 0,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_supply_order_history),
  KEY id_supply_order (id_supply_order),
  KEY id_employee (id_employee),
  KEY id_state (id_state)
) {charset_collate};
