-- Table of the Image model.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_image (
  id_image int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_product int(10) unsigned NOT NULL DEFAULT 0,
  position smallint(2) unsigned NOT NULL DEFAULT 0,
  cover tinyint(1) NOT NULL DEFAULT 0,
  legend varchar(128) NOT NULL DEFAULT '',
  id_attachment bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id_image),
  KEY id_product (id_product),
  KEY id_attachment (id_attachment)
) {charset_collate};
