-- Table of the StockMvt model.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_stock_mvt (
  id_stock_mvt int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_stock int(10) unsigned NOT NULL DEFAULT 0,
  id_order int(10) unsigned NOT NULL DEFAULT 0,
  id_supply_order int(10) unsigned NOT NULL DEFAULT 0,
  id_stock_mvt_reason int(10) unsigned NOT NULL DEFAULT 0,
  id_employee int(10) unsigned NOT NULL DEFAULT 0,
  employee_lastname varchar(32) NOT NULL DEFAULT '',
  employee_firstname varchar(32) NOT NULL DEFAULT '',
  physical_quantity int(11) NOT NULL DEFAULT 0,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sign tinyint(1) NOT NULL DEFAULT 1,
  price_te decimal(20,6) NOT NULL DEFAULT 0.000000,
  last_wa decimal(20,6) NOT NULL DEFAULT 0.000000,
  current_wa decimal(20,6) NOT NULL DEFAULT 0.000000,
  referer bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id_stock_mvt),
  KEY id_stock (id_stock),
  KEY id_order (id_order),
  KEY id_supply_order (id_supply_order),
  KEY id_stock_mvt_reason (id_stock_mvt_reason),
  KEY id_employee (id_employee)
) {charset_collate};
