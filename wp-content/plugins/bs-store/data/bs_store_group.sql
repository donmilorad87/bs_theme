-- Customer groups. reduction is a percentage taken off every price for the group's members.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_group (
  id_group int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(32) NOT NULL,
  reduction decimal(17,2) NOT NULL DEFAULT 0.00,
  price_display_method tinyint(4) NOT NULL DEFAULT 0,
  show_prices tinyint(1) unsigned NOT NULL DEFAULT 1,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_upd datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_group)
) {charset_collate};
