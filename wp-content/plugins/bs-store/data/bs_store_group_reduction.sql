-- Discount of a customer group on one category, in percent.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_group_reduction (
  id_group_reduction int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_group int(10) unsigned NOT NULL,
  id_category int(10) unsigned NOT NULL,
  reduction decimal(5,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY  (id_group_reduction),
  UNIQUE KEY id_group (id_group,id_category)
) {charset_collate};
