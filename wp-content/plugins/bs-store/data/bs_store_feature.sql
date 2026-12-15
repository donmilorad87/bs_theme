-- Product features (Material, Weight…) shown in the product data sheet.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_feature (
  id_feature int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(128) NOT NULL,
  position int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id_feature)
) {charset_collate};
