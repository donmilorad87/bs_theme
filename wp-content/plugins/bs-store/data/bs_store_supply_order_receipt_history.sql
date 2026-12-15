-- Table of the SupplyOrderReceiptHistory model.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_supply_order_receipt_history (
  id_supply_order_receipt_history int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_supply_order_detail int(10) unsigned NOT NULL DEFAULT 0,
  id_employee int(10) unsigned NOT NULL DEFAULT 0,
  employee_lastname varchar(32) NOT NULL DEFAULT '',
  employee_firstname varchar(32) NOT NULL DEFAULT '',
  id_supply_order_state int(10) unsigned NOT NULL DEFAULT 0,
  quantity int(11) NOT NULL DEFAULT 0,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_supply_order_receipt_history),
  KEY id_supply_order_detail (id_supply_order_detail),
  KEY id_employee (id_employee),
  KEY id_supply_order_state (id_supply_order_state)
) {charset_collate};
