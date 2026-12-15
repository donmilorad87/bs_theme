-- Table of the StockMvtReason model.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_stock_mvt_reason (
  id_stock_mvt_reason int(10) unsigned NOT NULL AUTO_INCREMENT,
  sign int(11) NOT NULL DEFAULT 1,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_upd datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  deleted tinyint(1) NOT NULL DEFAULT 0,
  name varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY  (id_stock_mvt_reason)
) {charset_collate};
