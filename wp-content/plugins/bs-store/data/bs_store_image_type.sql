-- Store image types (thirty bees image_type): a box width × height and the entities whose images get that size.
-- Each type is the WordPress image size bs-store-<name>. id_image_type_parent > 0 = alias: no own size, uses the parent's.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_image_type (
  id_image_type int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(64) NOT NULL,
  width int(10) unsigned NOT NULL DEFAULT 0,
  height int(10) unsigned NOT NULL DEFAULT 0,
  products tinyint(1) NOT NULL DEFAULT 1,
  categories tinyint(1) NOT NULL DEFAULT 1,
  manufacturers tinyint(1) NOT NULL DEFAULT 1,
  suppliers tinyint(1) NOT NULL DEFAULT 1,
  stores tinyint(1) NOT NULL DEFAULT 1,
  id_image_type_parent int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id_image_type),
  KEY name (name)
) {charset_collate};
