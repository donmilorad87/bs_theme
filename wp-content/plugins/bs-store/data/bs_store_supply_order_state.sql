-- Table of the SupplyOrderState model.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_supply_order_state (
  id_supply_order_state int(10) unsigned NOT NULL AUTO_INCREMENT,
  delivery_note tinyint(1) NOT NULL DEFAULT 0,
  editable tinyint(1) NOT NULL DEFAULT 0,
  receipt_state tinyint(1) NOT NULL DEFAULT 0,
  pending_receipt tinyint(1) NOT NULL DEFAULT 0,
  `enclosed` tinyint(1) NOT NULL DEFAULT 0,
  color varchar(32) NOT NULL DEFAULT '',
  name varchar(128) NOT NULL DEFAULT '',
  PRIMARY KEY  (id_supply_order_state)
) {charset_collate};
